(function (root, factory) {
    "use strict";
    const application = factory();
    if (typeof module === "object" && module.exports) module.exports = application;
    else application.mount(root);
})(typeof window === "undefined" ? globalThis : window, function () {
    "use strict";

    const WRONG_QR = "QR ini bukan untuk Akses SIMRS. Pindai QR Akses SIMRS dari halaman SIMRS.";
    const SESSION_CODES = new Set(["AUTH_REQUIRED", "AUTH_INVALID", "DEVICE_INVALID"]);
    const GPS_MAX_AGE = 10000;

    function accessError(message, code) {
        const error = new Error(message);
        error.code = code || "";
        return error;
    }

    function abortError() {
        const error = new Error("Pemindaian dihentikan.");
        error.name = "AbortError";
        return error;
    }

    // Decoding checks QR purpose only. Signature, owner, expiry and nonce are verified by the API.
    function parseQr(raw) {
        let token = String(raw || "").trim();
        if (!token || token.length > 8192) throw accessError(WRONG_QR, "WRONG_QR");
        if (/^https?:\/\//i.test(token)) {
            let parsed;
            try { parsed = new URL(token); }
            catch (error) { throw accessError(WRONG_QR, "WRONG_QR"); }
            const values = parsed.searchParams.getAll("token");
            if (values.length !== 1) throw accessError(WRONG_QR, "WRONG_QR");
            token = values[0].trim();
        }
        const match = /^([A-Za-z0-9_-]+)\.([a-fA-F0-9]{64})$/.exec(token);
        if (!match) throw accessError(WRONG_QR, "WRONG_QR");
        let payload;
        try {
            const base64 = match[1].replace(/-/g, "+").replace(/_/g, "/");
            payload = JSON.parse(atob(base64 + "=".repeat((4 - base64.length % 4) % 4)));
            if (!payload || !["simrs_access", "simrs_doctor_login"].includes(payload.purpose)) throw new Error("purpose");
        } catch (error) {
            throw accessError(WRONG_QR, "WRONG_QR");
        }
        return { token, purpose: payload.purpose };
    }

    function extractToken(raw) { return parseQr(raw).token; }

    function freshCoordinates(position, now) {
        const coords = position && position.coords;
        const timestamp = position && position.timestamp;
        if (!coords || typeof timestamp !== "number" || !Number.isFinite(timestamp) ||
            now - timestamp > GPS_MAX_AGE || timestamp - now > 1000 ||
            typeof coords.latitude !== "number" || !Number.isFinite(coords.latitude) || Math.abs(coords.latitude) > 90 ||
            typeof coords.longitude !== "number" || !Number.isFinite(coords.longitude) || Math.abs(coords.longitude) > 180 ||
            typeof coords.accuracy !== "number" || !Number.isFinite(coords.accuracy) || coords.accuracy < 0) {
            throw accessError("Lokasi terbaru belum tersedia. Aktifkan GPS lalu tekan Scan Lagi.", "LOCATION_INVALID");
        }
        return { lat: coords.latitude, lng: coords.longitude, accuracy: coords.accuracy };
    }

    function getFreshPosition(geolocation, signal) {
        return new Promise(function (resolve, reject) {
            if (!geolocation || typeof geolocation.getCurrentPosition !== "function") {
                reject(accessError("Lokasi tidak tersedia. Aktifkan GPS dan buka ARSITA melalui koneksi HTTPS.", "LOCATION_UNAVAILABLE"));
                return;
            }
            if (signal && signal.aborted) { reject(abortError()); return; }
            let settled = false;
            function finish(error, position) {
                if (settled) return;
                settled = true;
                if (signal) signal.removeEventListener("abort", cancelled);
                if (error) reject(error);
                else resolve(position);
            }
            function cancelled() { finish(abortError()); }
            if (signal) signal.addEventListener("abort", cancelled, { once: true });
            geolocation.getCurrentPosition(function (position) { finish(null, position); }, function (error) {
                const message = error && error.code === 1 ?
                    "Izin lokasi ditolak. Izinkan lokasi untuk ARSITA, lalu tekan Scan Lagi." :
                    error && error.code === 3 ? "Lokasi belum ditemukan. Aktifkan GPS lalu tekan Scan Lagi." :
                        "Lokasi belum tersedia. Periksa GPS Anda lalu tekan Scan Lagi.";
                finish(accessError(message, "LOCATION_UNAVAILABLE"));
            }, { enableHighAccuracy: true, maximumAge: 0, timeout: GPS_MAX_AGE });
        });
    }

    function createApiClient(options) {
        const service = options.service || "simrs_access";
        if (!["simrs_access", "simrs_doctor_login"].includes(service)) throw new Error("Layanan akses tidak dikenal.");
        const base = new URL("../index.php/api/" + service + "/", options.pageUrl);
        return async function request(path, body, signal) {
            const route = String(path).split("?")[0];
            const allowed = service === "simrs_access" ? ["me", "history", "inspect", "scan"] : ["inspect", "claim", "accounts", "authorize", "status", "cancel"];
            if (!allowed.includes(route)) throw new Error("Endpoint akses tidak dikenal.");
            if (path !== route) {
                if (route !== "history" || !String(path).startsWith("history?")) throw new Error("Endpoint akses tidak dikenal.");
                const query = new URLSearchParams(String(path).slice(8));
                const values = Object.fromEntries(query);
                const keys = Array.from(query.keys());
                if (!keys.length || new Set(keys).size !== keys.length || keys.some(key => !["page", "page_size", "month", "date"].includes(key))
                    || (values.page !== undefined && !/^[1-9]\d{0,8}$/.test(values.page))
                    || (values.page_size !== undefined && (!/^[1-9]\d?$/.test(values.page_size) || Number(values.page_size) > 50))
                    || (values.month !== undefined && !/^(20\d{2}|2100)-(0[1-9]|1[0-2])$/.test(values.month))
                    || (values.date !== undefined && (!/^\d{4}-\d{2}-\d{2}$/.test(values.date) || !values.month || values.date.slice(0, 7) !== values.month))) {
                    throw new Error("Endpoint akses tidak dikenal.");
                }
            }
            const token = options.getToken();
            if (!token) {
                options.onUnauthorized();
                throw accessError("Sesi Anda berakhir. Silakan masuk kembali.", "AUTH_REQUIRED");
            }
            const controller = new AbortController();
            let timedOut = false;
            function cancel() { controller.abort(); }
            if (signal && signal.aborted) throw abortError();
            if (signal) signal.addEventListener("abort", cancel, { once: true });
            const timer = setTimeout(function () { timedOut = true; controller.abort(); }, 20000);
            try {
                const response = await options.fetch(new URL(path, base).href, {
                    method: body === undefined ? "GET" : "POST",
                    headers: Object.assign({ Accept: "application/json", Authorization: "Bearer " + token },
                        body === undefined ? {} : { "Content-Type": "application/json" }),
                    cache: "no-store",
                    credentials: "same-origin",
                    referrerPolicy: "same-origin",
                    signal: controller.signal,
                    body: body === undefined ? undefined : JSON.stringify(body)
                });
                let result;
                try { result = await response.json(); }
                catch (error) {
                    if (response.status === 401) {
                        options.onUnauthorized();
                        throw accessError("Sesi Anda berakhir. Silakan masuk kembali.", "AUTH_INVALID");
                    }
                    throw accessError("Server belum dapat memproses permintaan. Silakan coba lagi.", "RESPONSE_INVALID");
                }
                if (response.status === 401 || (result && SESSION_CODES.has(result.code))) {
                    options.onUnauthorized();
                    throw accessError("Sesi Anda berakhir. Silakan masuk kembali.", "AUTH_INVALID");
                }
                if (!response.ok || !result || result.status !== true) {
                    const code = result && typeof result.code === "string" ? result.code : "REQUEST_FAILED";
                    const message = code === "QR_INVALID" ? WRONG_QR : result && result.message ? String(result.message) : "Permintaan gagal. Silakan coba lagi.";
                    const failure = accessError(message, code);
                    failure.data = result && result.data;
                    throw failure;
                }
                return result.data;
            } catch (error) {
                if (error.name === "AbortError" && timedOut) throw accessError("Server belum merespons. Periksa riwayat sebelum mencoba QR kembali.", "REQUEST_TIMEOUT");
                if (error instanceof TypeError) throw accessError("Tidak dapat terhubung ke server. Periksa koneksi lalu coba lagi.", "NETWORK_ERROR");
                throw error;
            } finally {
                clearTimeout(timer);
                if (signal) signal.removeEventListener("abort", cancel);
            }
        };
    }

    function createScanFlow(options) {
        let current = null;
        function ensureCurrent(operation) {
            if (current !== operation || operation.signal.aborted) throw abortError();
        }
        return {
            isBusy: function () { return current !== null; },
            cancel: function () { if (current) current.abort(); },
            run: async function (raw) {
                if (current) return false;
                const operation = new AbortController();
                current = operation;
                options.onBusy(true);
                try {
                    const qr = parseQr(raw);
                    if (qr.purpose !== "simrs_access") throw accessError(WRONG_QR, "WRONG_QR");
                    const token = qr.token;
                    options.onStage("Memeriksa QR Akses SIMRS…");
                    const inspected = await options.api("inspect", { token }, operation.signal);
                    ensureCurrent(operation);
                    if (!inspected || inspected.purpose !== "simrs_access" || typeof inspected.location_required !== "boolean") {
                        throw accessError("Informasi QR belum lengkap. Silakan pindai ulang QR Akses SIMRS.", "RESPONSE_INVALID");
                    }
                    if (inspected.approved === true) {
                        await options.onApproved(inspected);
                        return true;
                    }
                    let body = { token };
                    if (inspected.location_required) {
                        options.onStage("Memeriksa lokasi terbaru Anda…");
                        const position = await options.getPosition(operation.signal);
                        ensureCurrent(operation);
                        body = Object.assign(body, freshCoordinates(position, options.now()));
                    }
                    ensureCurrent(operation);
                    options.onStage("Menyetujui akses SIMRS…");
                    const result = await options.api("scan", body, operation.signal);
                    ensureCurrent(operation);
                    if (!result || result.approved !== true || result.purpose !== "simrs_access") {
                        throw accessError("Server belum mengonfirmasi akses. Periksa riwayat lalu coba lagi.", "RESPONSE_INVALID");
                    }
                    await options.onApproved(result);
                    return true;
                } catch (error) {
                    if (error.name !== "AbortError") options.onError(error);
                    return false;
                } finally {
                    if (current === operation) {
                        current = null;
                        options.onBusy(false);
                    }
                }
            }
        };
    }

    function groupAccounts(accounts) {
        const groups = new Map();
        (accounts || []).forEach(function (account) {
            const key = String(account.modul_id);
            if (!groups.has(key)) groups.set(key, { id: key, name: String(account.nama_modul || "Modul SIMRS"), accounts: [] });
            // A shared module/unit/room does not make two USER_IDs interchangeable.
            groups.get(key).accounts.push(account);
        });
        return Array.from(groups.values());
    }

    function createDoctorLoginFlow(options) {
        let session = null;
        let current = null;
        let timer = null;
        let pendingRef = null;
        let paused = false;
        const schedule = options.schedule || setTimeout;
        const unschedule = options.unschedule || clearTimeout;
        const now = options.now || Date.now;
        function emit(name, value) { if (typeof options[name] === "function") options[name](value); }
        function snapshot() { return session ? Object.assign({}, session, { accounts: session.accounts.slice() }) : null; }
        function ensure(operation) { if (current !== operation || operation.signal.aborted) throw abortError(); }
        function clearTimer() { if (timer !== null) unschedule(timer); timer = null; }
        function checkLive() {
            if (!session) throw accessError("Pindai QR komputer terlebih dahulu.", "CLAIM_REQUIRED");
            if (session.claim_expires_at <= Math.floor(now() / 1000)) throw accessError("Waktu memilih akses habis. Pindai QR komputer yang baru.", "CLAIM_EXPIRED");
        }
        async function execute(work) {
            if (current) return false;
            const operation = new AbortController(); current = operation; emit("onBusy", true);
            try { return await work(operation); }
            catch (error) { if (error.name !== "AbortError") emit("onError", error); return false; }
            finally { if (current === operation) { current = null; emit("onBusy", false); } }
        }
        async function coordinates(required, operation) {
            if (!required) return {};
            emit("onStage", "Memeriksa lokasi terbaru Anda…");
            const position = await options.getPosition(operation.signal);
            ensure(operation);
            return freshCoordinates(position, now());
        }
        async function loadAccounts(operation) {
            const data = await options.api("accounts", { login_ref: session.login_ref }, operation.signal);
            ensure(operation);
            if (!data || data.purpose !== "simrs_doctor_login" || !Array.isArray(data.accounts) || typeof data.location_required !== "boolean") {
                throw accessError("Daftar akun SIMRS belum tersedia. Silakan coba lagi.", "RESPONSE_INVALID");
            }
            if (data.active_session !== null && data.active_session !== undefined &&
                (!data.active_session || !/^[1-9]\d*$/.test(String(data.active_session.id)))) throw accessError("Informasi komputer aktif belum lengkap.", "RESPONSE_INVALID");
            session.accounts = data.accounts.filter(function (account) { return account && /^[1-9]\d*$/.test(String(account.simrs_user_id)) && Number(account.simrs_user_id) <= 2147483647; });
            if (data.account_locked !== undefined && typeof data.account_locked !== "boolean") throw accessError("Informasi akun belum lengkap.", "RESPONSE_INVALID");
            if ((session.account_locked && data.account_locked !== true) || (data.account_locked === true && session.accounts.length !== 1)) throw accessError("Akun verifikasi berubah. Mulai login kembali di SIMRS.", "RESPONSE_INVALID");
            session.account_locked = data.account_locked === true;
            session.location_required = data.location_required;
            session.active_session = data.active_session || null;
            if (session.account_locked) session.selected_id = String(session.accounts[0].simrs_user_id);
            if (session.selected_id && !session.accounts.some(function (account) { return String(account.simrs_user_id) === session.selected_id; })) session.selected_id = null;
            emit("onAccounts", snapshot());
            return data;
        }
        async function authorizeSelection(operation, confirmation) {
            const confirmed = Boolean(confirmation && confirmation.takeover_confirmed === true);
            if (session.active_session && !confirmed) { emit("onTakeoverRequired", snapshot()); return false; }
            const expected = confirmation && confirmation.expected_session_id !== undefined ? confirmation.expected_session_id : null;
            if (confirmed && (!session.active_session || String(expected) !== String(session.active_session.id))) {
                emit("onTakeoverRequired", snapshot()); return false;
            }
            checkLive();
            const gps = await coordinates(session.location_required, operation);
            ensure(operation);
            emit("onStage", "Mengirim persetujuan ke komputer…");
            let data;
            try {
                data = await options.api("authorize", Object.assign({ login_ref: session.login_ref, simrs_user_id: Number(session.selected_id), expected_session_id: confirmed ? String(expected) : null, takeover_confirmed: confirmed }, gps), operation.signal);
            } catch (error) {
                ensure(operation);
                if (["SESSION_ACTIVE", "SESSION_CHANGED"].includes(error.code)) { await refreshConfirmation(operation); return false; }
                throw error;
            }
            ensure(operation);
            if (!data || data.state !== "approved") throw accessError("Komputer belum menerima persetujuan. Silakan coba kembali.", "RESPONSE_INVALID");
            session.frozen = true; session.phase = "approved";
            emit("onAuthorized", snapshot()); emit("onStage", "Menunggu komputer menyelesaikan login SIMRS…"); schedulePoll(); return true;

        }
        function schedulePoll() {
            clearTimer();
            if (!paused && session && ["approved", "finalizing"].includes(session.phase)) timer = schedule(function () { timer = null; void poll(); }, 1500);
        }
        async function refreshConfirmation(operation) {
            await loadAccounts(operation);
            session.phase = "ready";
            emit("onStage", "Status komputer aktif berubah. Periksa dan konfirmasi kembali.");
            if (session.active_session) emit("onTakeoverRequired", snapshot());
            else emit("onAccounts", snapshot());
        }
        async function poll() {
            if (!session || !["approved", "finalizing"].includes(session.phase)) return false;
            return execute(async function (operation) {
                checkLive();
                const data = await options.api("status", { login_ref: session.login_ref }, operation.signal);
                ensure(operation);
                if (!data || typeof data.state !== "string") throw accessError("Status login belum tersedia.", "RESPONSE_INVALID");
                if (data.state === "completed") {
                    const finished = snapshot(); session = null; pendingRef = null; clearTimer();
                    emit("onCompleted", Object.assign({}, finished, { result: data }));
                    return true;
                }
                if (data.state === "needs_confirmation") { await refreshConfirmation(operation); return false; }
                if (["cancelled", "failed"].includes(data.state)) {
                    const error = accessError(data.message || "Login di komputer belum berhasil. Pindai QR baru untuk mencoba lagi.", data.error_code || "LOGIN_FAILED");
                    session = null; pendingRef = null; clearTimer(); emit("onEnded"); throw error;
                }
                if (data.state === "claimed") { session.phase = "ready"; emit("onAccounts", snapshot()); return false; }
                if (!["approved", "finalizing"].includes(data.state)) throw accessError("Status login belum dikenali. Periksa komputer Anda.", "RESPONSE_INVALID");
                session.phase = data.state; emit("onStage", "Menunggu komputer menyelesaikan login SIMRS…"); schedulePoll(); return true;
            }).then(function (result) {
                // Network failures do not authorize anything; status may be retried while the claim is live.
                if (session && ["approved", "finalizing"].includes(session.phase) && session.claim_expires_at > Math.floor(now() / 1000)) schedulePoll();
                return result;
            });
        }
        return {
            isBusy: function () { return current !== null; },
            hasSession: function () { return session !== null; },
            getState: snapshot,
            poll,
            run: async function (raw) {
                if (current || session) return false;
                return execute(async function (operation) {
                    const qr = parseQr(raw);
                    if (qr.purpose !== "simrs_doctor_login") throw accessError(WRONG_QR, "WRONG_QR");
                    emit("onStage", "Memeriksa QR login dokter…");
                    const inspected = await options.api("inspect", { token: qr.token }, operation.signal);
                    ensure(operation);
                    if (!inspected || inspected.purpose !== "simrs_doctor_login" || !/^[a-f0-9]{64}$/.test(String(inspected.login_ref)) || typeof inspected.location_required !== "boolean") throw accessError("Informasi QR komputer belum lengkap.", "RESPONSE_INVALID");
                    pendingRef = inspected.login_ref;
                    const gps = await coordinates(inspected.location_required, operation);
                    emit("onStage", "Menghubungkan akun Anda ke komputer…");
                    const claimed = await options.api("claim", Object.assign({ token: qr.token }, gps), operation.signal);
                    ensure(operation);
                    if (!claimed || claimed.purpose !== "simrs_doctor_login" || claimed.login_ref !== inspected.login_ref || !Number.isFinite(Number(claimed.claim_expires_at))) throw accessError("Komputer belum terhubung. Silakan pindai QR baru.", "RESPONSE_INVALID");
                    session = { login_ref: claimed.login_ref, claim_expires_at: Number(claimed.claim_expires_at), desktop: inspected.desktop || {}, location_required: inspected.location_required, accounts: [], active_session: null, selected_id: null, frozen: false, phase: "ready" };
                    await loadAccounts(operation);
                    if (session.account_locked) return authorizeSelection(operation);
                    emit("onStage", session.accounts.length ? "Pilih modul dan poli, lalu tekan Masuk di PC ini." : "Akun SIMRS Anda belum tersedia. Hubungi admin.");
                    return true;
                });
            },
            select: function (id) {
                if (!session || current || session.frozen || session.account_locked) return false;
                const selected = session.accounts.find(function (account) { return String(account.simrs_user_id) === String(id); });
                if (!selected) return false;
                session.selected_id = String(selected.simrs_user_id); emit("onSelection", snapshot()); return true;
            },
            authorize: async function (confirmation) {
                if (current) return false;
                if (!session || !session.selected_id) { emit("onError", accessError("Pilih akun dan akses SIMRS terlebih dahulu.", "ACCOUNT_REQUIRED")); return false; }
                const confirmed = Boolean(confirmation && confirmation.takeover_confirmed === true);
                if (session.active_session && !confirmed) { emit("onTakeoverRequired", snapshot()); return false; }
                const expected = confirmation && confirmation.expected_session_id !== undefined ? confirmation.expected_session_id : null;
                if (confirmed && (!session.active_session || String(expected) !== String(session.active_session.id))) {
                    emit("onTakeoverRequired", snapshot()); return false;
                }
                return execute(function (operation) { return authorizeSelection(operation, confirmation); });
            },
            cancel: function () {
                const ref = session ? session.login_ref : pendingRef;
                clearTimer(); session = null; pendingRef = null;
                if (current) current.abort();
                emit("onEnded");
                if (ref) void options.api("cancel", { login_ref: ref }).catch(function () { /* Existing PC access is preserved by the server. */ });
            },
            pause: function () { paused = true; clearTimer(); },
            resume: function () { paused = false; if (session && ["approved", "finalizing"].includes(session.phase)) void poll(); }
        };
    }

    function formatLoginAt(value) {
        if (value === null || value === undefined || value === "") return "Waktu tidak tersedia";
        let input = value;
        if (typeof input === "number") input *= 1000;
        else if (/^\d{4}-\d{2}-\d{2}[ T]\d{2}:\d{2}:\d{2}$/.test(input)) input = input.replace(" ", "T") + "+07:00";
        const date = new Date(input);
        if (!Number.isFinite(date.getTime())) return "Waktu tidak tersedia";
        return new Intl.DateTimeFormat("id-ID", { day: "numeric", month: "short", year: "numeric", hour: "2-digit", minute: "2-digit", timeZone: "Asia/Jakarta" }).format(date) + " WIB";
    }

    function mount(win, overrides) {
        const settings = overrides || {};
        const doc = win.document;
        if (!doc || !doc.getElementById("startSimrsScan")) return null;
        const el = {};
        ["simrsPreview", "startSimrsScan", "stopSimrsScan", "simrsStatus", "cameraPlaceholder", "cameraBadge", "accountHeading", "eligibilityNotice", "locationNotice", "reloadSimrsAccess", "approvalResult", "approvedModule", "approvedUser", "simrsHistory", "historyNotice", "refreshSimrsHistory", "openSimrsHistory", "closeSimrsHistory", "simrsHistoryOverlay", "previousSimrsHistory", "nextSimrsHistory", "simrsHistoryPage", "doctorLoginPanel", "doctorPcContext", "doctorAccountList", "selectedDoctorAccount", "doctorLoginNotice", "authorizeDoctorLogin", "cancelDoctorLogin", "doctorTakeoverOverlay", "activeDoctorSessionDetails", "confirmDoctorTakeover", "cancelDoctorTakeover"].forEach(function (id) { el[id] = doc.getElementById(id); });
        ["userHeaderName", "userHeaderPhoto", "userHeaderClock", "backToArsita", "scanLanding", "cameraOverlay", "cameraFrame", "cameraSnapshot", "cameraStatus", "scanReticle", "cameraFoundLabel", "toggleSimrsTorch", "doctorAccountSearch", "doctorAccountCount", "doctorAccountEmpty"].forEach(function (id) { el[id] = doc.getElementById(id); });
        let eligible = false;
        let loadingAccess = false;
        let loadingHistory = false;
        let scanner = null;
        let starting = false;
        let cameraRunning = false;
        let attempted = false;
        let cameraGeneration = 0;
        let leaving = false;
        let signedOut = false;
        let historyPage = 1;
        let historyHasMore = false;
        let historyFocus = null;
        let takeoverFocus = null;
        let expectedTakeoverId = null;
        let accountButtons = [];
        let finishingScan = false;
        let successPending = false;
        let successGeneration = 0;
        let scanAnimationTimer = null;
        let finishAnimation = null;
        let clockTimer = null;
        let calendar = null;
        let cameraFocus = null;
        let cameraFullscreen = false;
        const clientOptions = { pageUrl: win.location.href, fetch: function (url, options) { return win.fetch(url, options); },
            getToken: function () { return win.localStorage ? win.localStorage.getItem("jwt") : null; },
            onUnauthorized: function () {
                if (signedOut) return;
                signedOut = true;
                win.localStorage.removeItem("jwt");
                cleanup();
                win.location.replace("index.html");
            }
        };
        const api = settings.api || createApiClient(clientOptions);
        const doctorApi = settings.doctorApi || createApiClient(Object.assign({}, clientOptions, { service: "simrs_doctor_login" }));

        function setStatus(message, kind) {
            el.simrsStatus.textContent = String(message || "");
            el.simrsStatus.dataset.kind = kind || "info";
            if (el.cameraStatus) el.cameraStatus.textContent = String(message || "");
        }
        function buttonCopy(button, message, icon) {
            button.textContent = message;
            if (!icon || typeof button.prepend !== "function") return;
            const image = doc.createElement("i");
            image.className = "fa-solid " + icon;
            image.setAttribute("aria-hidden", "true");
            button.prepend(image);
        }
        function updateClock() {
            if (!el.userHeaderClock) return;
            el.userHeaderClock.textContent = new Intl.DateTimeFormat("id-ID", { weekday: "long", day: "numeric", month: "long", year: "numeric", hour: "2-digit", minute: "2-digit", second: "2-digit", hourCycle: "h23", timeZone: "Asia/Jakarta" }).format(new Date((settings.now || Date.now)()));
        }
        function controls() {
            const busy = flow.isBusy() || doctorFlow.isBusy() || doctorFlow.hasSession() || finishingScan || successPending;
            el.startSimrsScan.disabled = !eligible || starting || cameraRunning || busy || loadingAccess || signedOut;
            buttonCopy(el.startSimrsScan, attempted ? "Scan Lagi" : "Mulai Scan", "fa-qrcode");
            el.stopSimrsScan.hidden = !starting && !cameraRunning && !finishingScan;
            el.reloadSimrsAccess.disabled = starting || cameraRunning || busy || loadingAccess;
            el.cameraPlaceholder.hidden = cameraRunning || finishingScan;
            el.cameraBadge.hidden = !cameraRunning;
            if (el.scanLanding) el.scanLanding.hidden = doctorFlow.hasSession();
            if (el.openSimrsHistory) el.openSimrsHistory.disabled = starting || cameraRunning || busy;
            const doctorState = doctorFlow.getState();
            el.authorizeDoctorLogin.disabled = !doctorState || !doctorState.selected_id || doctorFlow.isBusy() || ["approved", "finalizing"].includes(doctorState.phase);
            accountButtons.forEach(function (button) { button.disabled = doctorFlow.isBusy() || Boolean(doctorState && doctorState.frozen); });
            if (el.doctorAccountSearch) el.doctorAccountSearch.disabled = doctorFlow.isBusy() || Boolean(doctorState && doctorState.frozen);
        }
        function closeCameraOverlay() {
            if (el.cameraOverlay) el.cameraOverlay.hidden = true;
            cameraFullscreen = false;
            if (el.cameraOverlay && doc.fullscreenElement === el.cameraOverlay && typeof doc.exitFullscreen === "function") {
                void Promise.resolve(doc.exitFullscreen()).catch(function () { /* The fixed overlay remains a supported fallback. */ });
            }
            if (doc.body && doc.body.classList) doc.body.classList.remove("camera-open");
            if (el.scanReticle && el.scanReticle.classList) el.scanReticle.classList.remove("is-found");
            if (el.cameraFoundLabel) el.cameraFoundLabel.hidden = true;
            if (el.cameraSnapshot) el.cameraSnapshot.hidden = true;
            if (cameraFocus && typeof cameraFocus.focus === "function" && !leaving) cameraFocus.focus();
        }
        function stopCamera(keepOverlay) {
            cameraGeneration++;
            starting = false;
            cameraRunning = false;
            if (!keepOverlay) {
                finishingScan = false;
                if (scanAnimationTimer !== null && typeof win.clearTimeout === "function") win.clearTimeout(scanAnimationTimer);
                scanAnimationTimer = null;
                if (finishAnimation) { const resolve = finishAnimation; finishAnimation = null; resolve(); }
                closeCameraOverlay();
            }
            if (el.toggleSimrsTorch) { el.toggleSimrsTorch.hidden = true; el.toggleSimrsTorch.disabled = false; el.toggleSimrsTorch.setAttribute("aria-pressed", "false"); }
            const previous = scanner;
            scanner = null;
            if (previous) {
                try { previous.destroy(); } catch (error) { /* Track cleanup below is still required. */ }
            }
            if (el.simrsPreview.srcObject && typeof el.simrsPreview.srcObject.getTracks === "function") {
                el.simrsPreview.srcObject.getTracks().forEach(function (track) { track.stop(); });
                el.simrsPreview.srcObject = null;
            }
        }
        async function detected(raw) {
            let qr;
            try { qr = parseQr(raw); }
            catch (error) { stopCamera(); setStatus(error.message, "error"); controls(); return; }
            finishingScan = true;
            if (el.cameraSnapshot && el.simrsPreview.videoWidth && typeof el.cameraSnapshot.getContext === "function") {
                try {
                    el.cameraSnapshot.width = el.simrsPreview.videoWidth;
                    el.cameraSnapshot.height = el.simrsPreview.videoHeight;
                    el.cameraSnapshot.getContext("2d").drawImage(el.simrsPreview, 0, 0);
                    el.cameraSnapshot.hidden = false;
                } catch (error) { el.cameraSnapshot.hidden = true; }
            }
            stopCamera(true);
            const generation = cameraGeneration;
            if (el.scanReticle && el.scanReticle.classList) el.scanReticle.classList.add("is-found");
            if (el.cameraFrame) el.cameraFrame.dataset.state = "found";
            if (el.cameraFoundLabel) el.cameraFoundLabel.hidden = false;
            setStatus("QR ditemukan. Menghubungkan ke SIMRS…");
            controls();
            if (el.cameraOverlay && typeof win.setTimeout === "function") {
                await new Promise(resolve => { finishAnimation = resolve; scanAnimationTimer = win.setTimeout(resolve, 380); });
                finishAnimation = null; scanAnimationTimer = null;
            }
            if (generation !== cameraGeneration || doc.hidden || leaving || signedOut) return;
            finishingScan = false;
            closeCameraOverlay();
            if (qr.purpose === "simrs_doctor_login") await doctorFlow.run(raw);
            else await flow.run(raw);
            controls();
        }
        function appendText(parent, tag, className, text) {
            const child = doc.createElement(tag);
            child.className = className || "";
            child.textContent = String(text === null || text === undefined ? "" : text);
            parent.append(child);
            return child;
        }
        function openOverlay(overlay, focus) {
            overlay.hidden = false;
            if (doc.body && doc.body.classList) doc.body.classList.add("dialog-open");
            if (focus && typeof focus.focus === "function") focus.focus();
        }
        function closeOverlay(overlay, focus) {
            overlay.hidden = true;
            if (el.simrsHistoryOverlay.hidden && el.doctorTakeoverOverlay.hidden && doc.body && doc.body.classList) doc.body.classList.remove("dialog-open");
            if (focus && typeof focus.focus === "function") focus.focus();
        }
        function renderHistoryItems(items) {
            el.simrsHistory.replaceChildren();
            items.forEach(function (item) {
                const card = doc.createElement("article");
                card.className = "history-card";
                const title = appendText(card, "h3", "", item.nama_modul || "Akses SIMRS");
                if (typeof title.prepend === "function") {
                    const icon = doc.createElement("i"); icon.className = "fa-solid " + moduleIcon(item.nama_modul); icon.setAttribute("aria-hidden", "true"); title.prepend(icon);
                }
                appendText(card, "time", "history-date", formatLoginAt(item.login_at));
                const details = [item.nama_unit, item.nama_ruang].filter(Boolean).join(" · ");
                if (details) appendText(card, "p", "history-details", details);
                const manual = item.access_method === "manual";
                const locationText = item.access_method === "password" ? "Username/password · Tanpa scan QR ARSITA" : manual ? "Manual · Persetujuan admin" : item.location_required === true ? "Lokasi diperiksa" : item.location_required === false ? "Tanpa pemeriksaan lokasi" : "Status lokasi tidak tersedia";
                appendText(card, "span", "location-tag", locationText);
                if (item.nama_user) appendText(card, "p", "muted", item.nama_user);
                if (manual && item.decided_by_name) appendText(card, "p", "muted", "Disetujui oleh " + String(item.decided_by_name));
                if (item.client_ip || item.session_status || item.logout_at) {
                    let sessionText = item.session_status === "active" && !item.logout_at ? "Sesi aktif" : "Sesi ditutup";
                    if (item.logout_at) {
                        const reasons = { akses_diubah: "Pengaturan akses berubah", logout_manual: "Logout", pindah_pc: "Akses dipindahkan ke PC lain", kedaluwarsa: "Masa akses berakhir", timeout: "Batas waktu tidak aktif", takeover: "Akses dipindahkan", replaced: "Akses dipindahkan", taken_over: "Akses dipindahkan", logout: "Logout", user_logout: "Logout", idle_timeout: "Batas waktu tidak aktif", expired: "Masa akses berakhir", absolute_timeout: "Masa akses berakhir" };
                        sessionText = (reasons[item.logout_reason] || "Sesi ditutup") + " · " + formatLoginAt(item.logout_at);
                    }
                    appendText(card, "p", "history-session-state", [item.client_ip ? "PC " + String(item.client_ip) : "", sessionText].filter(Boolean).join(" · "));
                }
                el.simrsHistory.append(card);
            });
        }
        async function refreshHistory(requestedPage) {
            if (calendar) return calendar.reload();
            if (loadingHistory || signedOut || leaving) return;
            loadingHistory = true;
            el.refreshSimrsHistory.disabled = true;
            el.previousSimrsHistory.disabled = true;
            el.nextSimrsHistory.disabled = true;
            el.historyNotice.textContent = "Memuat riwayat akses…";
            try {
                const page = Number.isInteger(requestedPage) && requestedPage > 0 ? requestedPage : historyPage;
                const data = await api("history?page=" + page + "&page_size=20");
                if (leaving || signedOut) return;
                if (!data || !Array.isArray(data.items)) throw new Error("Riwayat belum tersedia. Tekan Perbarui untuk mencoba lagi.");
                renderHistoryItems(data.items);
                historyPage = Number.isInteger(data.page) ? data.page : page;
                historyHasMore = data.has_more === true;
                el.simrsHistoryPage.textContent = "Halaman " + historyPage + (typeof data.total === "number" ? " · " + data.total + " akses" : "");
                el.historyNotice.textContent = data.items.length ? "Riwayat diurutkan dari akses terbaru." : "Belum ada riwayat akses SIMRS.";
            } catch (error) {
                if (!leaving && !signedOut) el.historyNotice.textContent = error.message || "Riwayat belum dapat dimuat. Tekan Perbarui untuk mencoba lagi.";
            } finally {
                loadingHistory = false;
                el.refreshSimrsHistory.disabled = false;
                el.previousSimrsHistory.disabled = historyPage <= 1;
                el.nextSimrsHistory.disabled = !historyHasMore;
            }
        }
        async function completeSuccess(moduleName, verifiedOnly) {
            if (successPending || leaving || signedOut) return;
            successPending = true;
            const generation = ++successGeneration;
            controls();
            try {
                const popup = settings.successAlert || (win.Swal && typeof win.Swal.fire === "function" ? options => win.Swal.fire(options) : null);
                const message = verifiedOnly ? "Verifikasi SIMRS berhasil" : "Login SIMRS berhasil";
                if (popup) await popup({ icon: "success", title: message, text: moduleName || "Silakan lanjutkan di komputer Anda.", confirmButtonText: "Kembali ke Absen", confirmButtonColor: "#7a3b12", timer: 2200, timerProgressBar: true, allowOutsideClick: false });
                else if (typeof win.alert === "function") win.alert(message + (moduleName ? ". " + moduleName : ""));
            } catch (error) {
                // A popup failure must not undo an already confirmed login.
                if (typeof win.alert === "function") win.alert(verifiedOnly ? "Verifikasi SIMRS berhasil." : "Login SIMRS berhasil.");
            } finally {
                if (generation === successGeneration && !leaving && !signedOut) {
                    if (settings.navigate) settings.navigate("scan.html");
                    else if (typeof win.location.replace === "function") win.location.replace("scan.html");
                    else win.location.href = "scan.html";
                }
            }
        }
        const flow = createScanFlow({ api,
            now: settings.now || Date.now,
            getPosition: settings.getPosition || function (signal) { return getFreshPosition(win.navigator.geolocation, signal); },
            onBusy: function () { controls(); },
            onStage: function (message) { setStatus(message); },
            onApproved: async function (data) {
                el.approvalResult.hidden = false;
                el.approvedModule.textContent = data.module && data.module.name ? String(data.module.name) : "SIMRS";
                el.approvedUser.textContent = String(data.nama_dokter || data.nama_user || "");
                setStatus("Akses SIMRS disetujui. Silakan lanjutkan di SIMRS.", "success");
                if (!el.simrsHistoryOverlay.hidden) await refreshHistory(1);
                await completeSuccess(el.approvedModule.textContent, true);
            },
            onError: function (error) {
                setStatus(error.message || "Akses belum dapat disetujui. Silakan coba lagi.", "error");
                if (error.code === "NOT_ELIGIBLE") {
                    eligible = false;
                    el.eligibilityNotice.textContent = error.message;
                }
            }
        });

        function moduleIcon(name) {
            const label = String(name || "").toLowerCase();
            if (/admin/.test(label)) return "fa-user-shield";
            if (/operasi/.test(label)) return "fa-kit-medical";
            if (/klinik|poli/.test(label)) return "fa-stethoscope";
            if (/igd|darurat/.test(label)) return "fa-truck-medical";
            if (/rawat.?inap|ranap/.test(label)) return "fa-bed-pulse";
            if (/pendaftaran/.test(label)) return "fa-hospital-user";
            if (/keuangan|kasir/.test(label)) return "fa-coins";
            if (/radiologi/.test(label)) return "fa-x-ray";
            if (/laboratorium/.test(label)) return "fa-flask";
            return "fa-layer-group";
        }
        function filterDoctorAccounts() {
            const query = el.doctorAccountSearch ? String(el.doctorAccountSearch.value || "").trim().toLocaleLowerCase("id-ID") : "";
            let visible = 0;
            accountButtons.forEach(function (button) { button.hidden = query !== "" && !button.dataset.search.includes(query); if (!button.hidden) visible++; });
            if (el.doctorAccountCount) el.doctorAccountCount.textContent = visible + " akses" + (query ? " ditemukan" : " tersedia");
            if (el.doctorAccountEmpty) el.doctorAccountEmpty.hidden = visible !== 0;
        }
        function renderDoctorAccounts(state) {
            el.doctorLoginPanel.hidden = false;
            el.doctorPcContext.textContent = state.desktop && state.desktop.ip ? "Komputer: " + String(state.desktop.ip) : "Komputer SIMRS terhubung dengan akun Anda.";
            el.doctorAccountList.replaceChildren(); accountButtons = [];
            groupAccounts(state.accounts).forEach(function (group) {
                group.accounts.forEach(function (account) {
                    const choice = appendText(el.doctorAccountList, "button", "doctor-account-choice", "");
                    choice.type = "button"; choice.dataset.userId = String(account.simrs_user_id);
                    choice.dataset.search = [account.nama_modul, account.nama_unit, account.nama_ruang, account.nama_user].filter(Boolean).join(" ").toLocaleLowerCase("id-ID");
                    choice.setAttribute("aria-pressed", String(state.selected_id === String(account.simrs_user_id)));
                    const copy = appendText(choice, "span", "account-choice-copy", "");
                    appendText(copy, "strong", "", account.nama_unit || account.nama_modul || "Akses SIMRS");
                    if (account.nama_unit && account.nama_unit !== account.nama_modul) appendText(copy, "span", "module-label", account.nama_modul || "SIMRS");
                    appendText(copy, "small", "", [account.nama_ruang, account.nama_user ? "Akun: " + String(account.nama_user) : "Akun " + account.simrs_user_id].filter(Boolean).join(" · "));
                    const image = appendText(choice, "span", "module-icon", "");
                    const glyph = appendText(image, "i", "fa-solid " + moduleIcon(account.nama_modul), ""); glyph.setAttribute("aria-hidden", "true");
                    const check = appendText(choice, "i", "fa-solid fa-circle-check account-choice-check", ""); check.setAttribute("aria-hidden", "true");
                    choice.addEventListener("click", function () { doctorFlow.select(account.simrs_user_id); });
                    accountButtons.push(choice);
                });
            });
            filterDoctorAccounts();
            renderDoctorSelection(state);
            if (typeof el.doctorLoginPanel.scrollIntoView === "function" && !state.frozen) el.doctorLoginPanel.scrollIntoView({ behavior: "smooth", block: "start" });
        }
        function renderDoctorSelection(state) {
            const account = state.accounts.find(function (item) { return String(item.simrs_user_id) === state.selected_id; });
            accountButtons.forEach(function (button) { button.setAttribute("aria-pressed", String(button.dataset.userId === state.selected_id)); });
            el.selectedDoctorAccount.hidden = !account;
            el.selectedDoctorAccount.textContent = account ? [account.nama_modul, account.nama_unit, account.nama_ruang, account.nama_user].filter(Boolean).join(" · ") : "";
            el.doctorLoginNotice.textContent = state.frozen ? "Persetujuan terkirim. Tunggu komputer menyelesaikan login." : account ? "Pastikan pilihan dan komputer Anda benar sebelum melanjutkan." : "Pilih akun SIMRS yang akan digunakan.";
            controls();
        }
        function showTakeover(state) {
            if (!state || !state.active_session) {
                closeOverlay(el.doctorTakeoverOverlay, takeoverFocus);
                setStatus("Akses sebelumnya sudah berakhir. Tekan Masuk di PC ini untuk melanjutkan.");
                return;
            }
            const active = state.active_session;
            expectedTakeoverId = String(active.id);
            el.activeDoctorSessionDetails.replaceChildren();
            appendText(el.activeDoctorSessionDetails, "strong", "", [active.nama_modul, active.nama_unit, active.nama_ruang].filter(Boolean).join(" · ") || "Akses SIMRS aktif");
            appendText(el.activeDoctorSessionDetails, "p", "", "Perangkat: " + String(active.client_ip || "Alamat tidak tersedia"));
            appendText(el.activeDoctorSessionDetails, "p", "", "Masuk: " + formatLoginAt(active.logged_in_at));
            takeoverFocus = doc.activeElement || el.authorizeDoctorLogin;
            openOverlay(el.doctorTakeoverOverlay, el.cancelDoctorTakeover);
        }
        const doctorFlow = createDoctorLoginFlow({ api: doctorApi, now: settings.now || Date.now,
            getPosition: settings.getPosition || function (signal) { return getFreshPosition(win.navigator.geolocation, signal); },
            schedule: settings.schedule, unschedule: settings.unschedule,
            onBusy: controls, onStage: setStatus, onAccounts: renderDoctorAccounts, onSelection: renderDoctorSelection,
            onTakeoverRequired: showTakeover,
            onAuthorized: renderDoctorAccounts,
            onError: function (error) { setStatus(error.message || "Login SIMRS belum berhasil. Silakan coba lagi.", "error"); el.doctorLoginNotice.textContent = error.message || ""; },
            onEnded: function () { el.doctorLoginPanel.hidden = true; closeOverlay(el.doctorTakeoverOverlay, takeoverFocus); accountButtons = []; },
            onCompleted: function (state) {
                el.doctorLoginPanel.hidden = true; closeOverlay(el.doctorTakeoverOverlay, takeoverFocus);
                const account = state.accounts.find(function (item) { return String(item.simrs_user_id) === state.selected_id; });
                el.approvalResult.hidden = false;
                el.approvedModule.textContent = account ? [account.nama_modul, account.nama_unit, account.nama_ruang].filter(Boolean).join(" · ") : "SIMRS";
                el.approvedUser.textContent = account ? String(account.nama_user || "") : "";
                setStatus("SIMRS sudah terbuka di komputer Anda.", "success");
                if (!el.simrsHistoryOverlay.hidden) void refreshHistory(1);
                controls();
                void completeSuccess(el.approvedModule.textContent, false);
            }
        });

        function renderTolerance(data) {
            const panel = doc.getElementById('simrsTolerance');
            if (!panel) return;
            panel.hidden = !data || data.eligible !== true || !Object.prototype.hasOwnProperty.call(data, 'tolerance');
            if (panel.hidden) return;
            const info = win.SimrsTolerance ? win.SimrsTolerance.presentation(data.tolerance) : { available: false, label: 'Informasi toleransi belum tersedia', periodLabel: '', detail: 'Muat ulang untuk memeriksa penggunaan toleransi.' };
            panel.classList.toggle('has-violations', info.available && info.violations > 0);
            panel.classList.toggle('has-qr-today', info.available && info.todayQr === true);
            doc.getElementById('simrsTolerancePeriod').textContent = info.periodLabel;
            doc.getElementById('simrsToleranceUsage').textContent = info.available ? 'Penggunaan bulan ini: ' + info.label : info.label;
            doc.getElementById('simrsToleranceDetail').textContent = info.detail;
            const progress = doc.getElementById('simrsToleranceProgress');
            progress.hidden = !info.available;
            if (info.available) { progress.value = info.percent; progress.setAttribute('aria-label', 'Penggunaan toleransi ' + info.percent + '%'); }
        }

        async function loadAccess() {
            if (loadingAccess || flow.isBusy() || doctorFlow.isBusy() || doctorFlow.hasSession() || cameraRunning || starting || signedOut || leaving) return;
            loadingAccess = true;
            eligible = false;
            controls();
            setStatus("Memeriksa akses akun Anda…");
            renderTolerance(null);
            el.locationNotice.hidden = true;
            try {
                const data = await api("me");
                if (leaving || signedOut) return;
                if (!data || typeof data.eligible !== "boolean") throw new Error("Informasi akses belum tersedia. Tekan Muat ulang akses.");
                eligible = data.eligible;
                renderTolerance(data);
                el.accountHeading.textContent = String(data.nama || "Akun ARSITA");
                if (el.userHeaderName) el.userHeaderName.textContent = String(data.nama || "Akun ARSITA");
                if (el.userHeaderPhoto && typeof data.photo_url === "string") {
                    try {
                        const photo = new URL(data.photo_url, win.location.href);
                        if (photo.origin === new URL(win.location.href).origin && /^https?:$/.test(photo.protocol)) el.userHeaderPhoto.src = photo.href;
                    } catch (error) { /* Keep the local default avatar. */ }
                }
                const directPassword = data.qr_required === false || data.st_akses_simrs === 1 || data.st_akses_simrs === "1";
                el.eligibilityNotice.textContent = eligible ? (directPassword ? "Akun Anda dapat login SIMRS menggunakan username/password tanpa scan QR ARSITA." : "Akun Anda siap untuk mengakses SIMRS.") : String(data.eligibility_message || "Akses SIMRS tersedia untuk dokter dengan mapping pegawai SIMRS. Hubungi admin untuk melengkapi data Anda.");
                el.locationNotice.hidden = !eligible;
                el.locationNotice.textContent = directPassword ? "Untuk login langsung, gunakan Login Akun pada SIMRS. Scan di halaman ini bersifat opsional." : "Lokasi Anda diperiksa saat memindai QR.";
                setStatus(eligible ? (directPassword ? "Login langsung tersedia melalui username/password SIMRS. Scan QR tetap tersedia bila dipilih." : "Tekan Mulai Scan, lalu arahkan kamera ke QR Akses SIMRS.") : el.eligibilityNotice.textContent);
            } catch (error) {
                if (!leaving && !signedOut) {
                    el.accountHeading.textContent = "Akun ARSITA";
                    el.eligibilityNotice.textContent = error.message || "Akses belum dapat dimuat.";
                    setStatus(el.eligibilityNotice.textContent, "error");
                }
            } finally {
                loadingAccess = false;
                controls();
            }
        }

        async function startCamera() {
            if (!eligible || cameraRunning || starting || finishingScan || successPending || flow.isBusy() || doctorFlow.isBusy() || doctorFlow.hasSession() || doc.hidden || signedOut) return;
            starting = true;
            attempted = true;
            el.approvalResult.hidden = true;
            if (!el.simrsHistoryOverlay.hidden) { if (calendar) calendar.close(); closeOverlay(el.simrsHistoryOverlay, null); }
            if (el.cameraOverlay) {
                cameraFocus = doc.activeElement || el.startSimrsScan;
                el.cameraOverlay.hidden = false;
                if (doc.body && doc.body.classList) doc.body.classList.add("camera-open");
                if (el.cameraFrame) el.cameraFrame.dataset.state = "scanning";
                if (el.scanReticle && el.scanReticle.style) { el.scanReticle.style.removeProperty("--qr-left"); el.scanReticle.style.removeProperty("--qr-top"); el.scanReticle.style.removeProperty("--qr-width"); el.scanReticle.style.removeProperty("--qr-height"); }
                el.stopSimrsScan.focus();
            }
            const generation = ++cameraGeneration;
            if (el.cameraOverlay && typeof el.cameraOverlay.requestFullscreen === "function") {
                try {
                    void Promise.resolve(el.cameraOverlay.requestFullscreen({ navigationUI: "hide" })).then(function () {
                        if (generation === cameraGeneration && !el.cameraOverlay.hidden && doc.fullscreenElement === el.cameraOverlay) cameraFullscreen = true;
                        else if (doc.fullscreenElement === el.cameraOverlay && typeof doc.exitFullscreen === "function") void Promise.resolve(doc.exitFullscreen()).catch(function () {});
                    }).catch(function () { /* iOS and browsers without fullscreen permission use the fixed viewport overlay. */ });
                } catch (error) { /* The camera also works without the browser fullscreen API. */ }
            }
            controls();
            setStatus("Menyiapkan kamera…");
            try {
                const QrScanner = settings.loadScanner ? await settings.loadScanner() : (await import("./qr-scanner.min.js")).default;
                if (generation !== cameraGeneration || doc.hidden || leaving) return;
                const instance = new QrScanner(el.simrsPreview, function (result) {
                    if (generation !== cameraGeneration || !cameraRunning || finishingScan || flow.isBusy() || doctorFlow.isBusy() || doctorFlow.hasSession() || doc.hidden) return;
                    const raw = typeof result === "string" ? result : result && result.data;
                    if (el.scanReticle && el.scanReticle.style && result && Array.isArray(result.cornerPoints) && el.simrsPreview.videoWidth && typeof el.simrsPreview.getBoundingClientRect === "function") {
                        const rect = el.simrsPreview.getBoundingClientRect();
                        const scale = Math.max(rect.width / el.simrsPreview.videoWidth, rect.height / el.simrsPreview.videoHeight);
                        const xs = result.cornerPoints.map(point => point.x), ys = result.cornerPoints.map(point => point.y);
                        if (xs.every(Number.isFinite) && ys.every(Number.isFinite) && xs.length >= 4) {
                            const left = Math.min(...xs) * scale - (el.simrsPreview.videoWidth * scale - rect.width) / 2;
                            const top = Math.min(...ys) * scale - (el.simrsPreview.videoHeight * scale - rect.height) / 2;
                            const width = (Math.max(...xs) - Math.min(...xs)) * scale;
                            const height = (Math.max(...ys) - Math.min(...ys)) * scale;
                            if (width > 20 && height > 20 && left >= 0 && top >= 0 && left + width <= rect.width && top + height <= rect.height) {
                                el.scanReticle.style.setProperty("--qr-left", (left + width / 2) + "px"); el.scanReticle.style.setProperty("--qr-top", (top + height / 2) + "px");
                                el.scanReticle.style.setProperty("--qr-width", width + "px"); el.scanReticle.style.setProperty("--qr-height", height + "px");
                            }
                        }
                    }
                    void detected(raw);
                }, { preferredCamera: "environment", returnDetailedScanResult: true, highlightScanRegion: false, highlightCodeOutline: true, maxScansPerSecond: 5 });
                scanner = instance;
                await instance.start();
                if (generation !== cameraGeneration || doc.hidden || leaving) {
                    instance.destroy();
                    return;
                }
                starting = false;
                cameraRunning = true;
                setStatus("Arahkan kamera ke QR Akses SIMRS milik Anda.");
                if (el.toggleSimrsTorch && typeof instance.hasFlash === "function") {
                    void instance.hasFlash().then(function (available) {
                        if (generation === cameraGeneration && scanner === instance && cameraRunning) el.toggleSimrsTorch.hidden = !available;
                    }).catch(function () { /* Flash remains hidden on unsupported devices. */ });
                }
            } catch (error) {
                if (generation !== cameraGeneration || leaving) return;
                stopCamera();
                const denied = error && (error.name === "NotAllowedError" || /permission|denied/i.test(error.message || String(error)));
                setStatus(denied ? "Izin kamera ditolak. Izinkan kamera untuk ARSITA, lalu tekan Scan Lagi." : "Kamera belum tersedia. Periksa izin kamera dan gunakan koneksi HTTPS, lalu tekan Scan Lagi.", "error");
            } finally { controls(); }
        }
        function stop() {
            stopCamera();
            flow.cancel();
            doctorFlow.cancel();
            setStatus("Pemindaian dihentikan. Tekan Scan Lagi untuk memulai kembali.");
            controls();
        }
        function cleanup() {
            successGeneration++;
            successPending = false;
            stopCamera();
            flow.cancel();
            doctorFlow.cancel();
            if (calendar) calendar.close();
            if (clockTimer !== null && typeof win.clearInterval === "function") win.clearInterval(clockTimer);
            clockTimer = null;
        }
        if (win.ArsitaSimrsHistoryCalendar && doc.getElementById("simrsCalendar")) {
            calendar = win.ArsitaSimrsHistoryCalendar.createHistoryCalendar({ document: doc, api, now: settings.now || Date.now,
                onItems: renderHistoryItems, onNotice: function (message, kind) { el.historyNotice.textContent = message || ""; el.historyNotice.dataset.kind = kind || "info"; },
                onBusy: function (busy) { loadingHistory = busy; }
            });
        }
        if (el.doctorAccountSearch) el.doctorAccountSearch.addEventListener("input", filterDoctorAccounts);
        if (el.toggleSimrsTorch) el.toggleSimrsTorch.addEventListener("click", async function () {
            const current = scanner;
            if (!cameraRunning || !current || typeof current.toggleFlash !== "function") return;
            el.toggleSimrsTorch.disabled = true;
            try {
                await current.toggleFlash();
                if (current !== scanner || !cameraRunning) return;
                const on = typeof current.isFlashOn === "function" && current.isFlashOn();
                el.toggleSimrsTorch.setAttribute("aria-pressed", String(on));
                el.toggleSimrsTorch.setAttribute("aria-label", on ? "Matikan lampu" : "Nyalakan lampu");
                el.toggleSimrsTorch.dataset.active = String(on);
            } catch (error) { if (el.cameraStatus) el.cameraStatus.textContent = "Lampu kamera tidak tersedia pada perangkat ini."; }
            finally { el.toggleSimrsTorch.disabled = false; }
        });
        if (el.backToArsita) el.backToArsita.addEventListener("click", function () { leaving = true; cleanup(); });
        if (el.userHeaderPhoto) {
            el.userHeaderPhoto.addEventListener("load", function () { el.userHeaderPhoto.hidden = false; });
            el.userHeaderPhoto.addEventListener("error", function () { el.userHeaderPhoto.hidden = true; });
        }
        el.startSimrsScan.addEventListener("click", function () { void startCamera(); });
        el.stopSimrsScan.addEventListener("click", stop);
        el.reloadSimrsAccess.addEventListener("click", function () { void loadAccess(); });
        if (!calendar) {
            el.refreshSimrsHistory.addEventListener("click", function () { void refreshHistory(); });
            el.previousSimrsHistory.addEventListener("click", function () { if (historyPage > 1) void refreshHistory(historyPage - 1); });
            el.nextSimrsHistory.addEventListener("click", function () { if (historyHasMore) void refreshHistory(historyPage + 1); });
        }
        el.openSimrsHistory.addEventListener("click", function () { historyFocus = doc.activeElement || el.openSimrsHistory; openOverlay(el.simrsHistoryOverlay, el.closeSimrsHistory); if (calendar) void calendar.open(); else void refreshHistory(1); });
        function closeHistory() { if (calendar) calendar.close(); closeOverlay(el.simrsHistoryOverlay, historyFocus); }
        el.closeSimrsHistory.addEventListener("click", closeHistory);
        el.authorizeDoctorLogin.addEventListener("click", function () { void doctorFlow.authorize(); });
        el.confirmDoctorTakeover.addEventListener("click", function () { const id = expectedTakeoverId; closeOverlay(el.doctorTakeoverOverlay, takeoverFocus); void doctorFlow.authorize({ takeover_confirmed: true, expected_session_id: id }); });
        el.cancelDoctorTakeover.addEventListener("click", function () { doctorFlow.cancel(); setStatus("Pemindahan dibatalkan. Akses di komputer sebelumnya tetap berlaku."); controls(); });
        el.cancelDoctorLogin.addEventListener("click", stop);
        [el.simrsHistoryOverlay, el.doctorTakeoverOverlay].forEach(function (overlay) { overlay.addEventListener("click", function (event) { if (event.target !== overlay) return; if (overlay === el.simrsHistoryOverlay) closeHistory(); }); });
        doc.addEventListener("keydown", function (event) {
            if (el.cameraOverlay && !el.cameraOverlay.hidden && event.key === "Escape") { event.preventDefault(); stop(); return; }
            const overlay = el.cameraOverlay && !el.cameraOverlay.hidden ? el.cameraOverlay : !el.doctorTakeoverOverlay.hidden ? el.doctorTakeoverOverlay : !el.simrsHistoryOverlay.hidden ? el.simrsHistoryOverlay : null;
            if (!overlay) return;
            if (event.key === "Escape") { event.preventDefault(); if (overlay === el.doctorTakeoverOverlay) el.cancelDoctorTakeover.click(); else closeHistory(); }
            if (event.key === "Tab") {
                const focusable = Array.from(overlay.querySelectorAll("button:not(:disabled), input:not(:disabled), [tabindex='0']")).filter(function (item) { return !item.hidden && item.getClientRects().length; });
                const first = focusable[0], last = focusable[focusable.length - 1];
                if (!first) return;
                if (event.shiftKey && (doc.activeElement === first || !overlay.contains(doc.activeElement))) { event.preventDefault(); last.focus(); }
                else if (!event.shiftKey && (doc.activeElement === last || !overlay.contains(doc.activeElement))) { event.preventDefault(); first.focus(); }
            }
        });
        doc.addEventListener("visibilitychange", function () {
            if (doc.hidden && (cameraRunning || starting || finishingScan || flow.isBusy())) stop();
            if (doc.hidden) doctorFlow.pause(); else doctorFlow.resume();
        });
        doc.addEventListener("fullscreenchange", function () {
            if (cameraFullscreen && doc.fullscreenElement !== el.cameraOverlay) {
                cameraFullscreen = false;
                if (cameraRunning || starting || finishingScan) stop();
            }
        });
        win.addEventListener("pagehide", function () { leaving = true; cleanup(); });
        win.addEventListener("beforeunload", cleanup);
        win.addEventListener("pageshow", function () {
            if (!leaving) return;
            leaving = false;
            successPending = false;
            el.approvalResult.hidden = true;
            updateClock();
            if (el.userHeaderClock && typeof win.setInterval === "function" && clockTimer === null) clockTimer = win.setInterval(updateClock, 1000);
            void loadAccess();
            if (!el.simrsHistoryOverlay.hidden) { if (calendar) void calendar.open(); else void refreshHistory(); }
        });
        el.simrsHistoryOverlay.hidden = true; el.doctorTakeoverOverlay.hidden = true; el.doctorLoginPanel.hidden = true;
        if (el.cameraOverlay) el.cameraOverlay.hidden = true;
        updateClock();
        if (el.userHeaderClock && typeof win.setInterval === "function") clockTimer = win.setInterval(updateClock, 1000);
        controls();
        void loadAccess();
        return { refreshHistory, loadAccess, startCamera, stop, cleanup, doctorFlow };
    }

    return { extractToken, parseQr, freshCoordinates, getFreshPosition, createApiClient, createScanFlow, createDoctorLoginFlow, groupAccounts, formatLoginAt, mount };
});
