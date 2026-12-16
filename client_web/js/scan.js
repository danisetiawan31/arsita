/* ================== DOM ================== */
const video = document.getElementById('preview');
const statusEl = document.getElementById('status');
const btnScan = document.getElementById('btnScan');

/* ================== GLOBAL ================== */
let scanner = null;
let isProcessing = false;
let scanRetryCooldownUntil = 0;
let scanRetryCooldownTimer = null;

/* ================== iPhone / iPad ==================
 * iOS tidak aman memakai trik HTMLAudio volume 0.0001 sebagai "silent arm".
 * Error sound di iOS hanya memakai Web Audio setelah benar-benar ada hasil error.
 */
const IS_IOS_DEVICE = (() => {
    const ua = navigator.userAgent || navigator.vendor || "";
    const platform = navigator.platform || "";
    const touchPoints = Number(navigator.maxTouchPoints || 0);

    // Deteksi klasik iPhone/iPad/iPod.
    const classicIOS = /iPad|iPhone|iPod/i.test(ua);

    // iPadOS modern kadang mengaku sebagai Mac.
    const ipadDesktopMode =
        platform === "MacIntel" &&
        touchPoints > 1;

    // Safari / Chrome / WebView di iOS semuanya memakai AppleWebKit.
    // Fallback ini mencegah iPhone yang UA-nya dibungkus aplikasi lolos
    // lalu menjalankan trik error.mp3 volume 0.0001 yang bisa terdengar keras.
    const appleTouchWebKit =
        /AppleWebKit/i.test(ua) &&
        touchPoints > 0 &&
        !/Android/i.test(ua);

    return classicIOS || ipadDesktopMode || appleTouchWebKit;
})();

/*
 * ================================================================
 * AUDIO HASIL PRESENSI - FIX KHUSUS ERROR LOKASI / ANDROID WEBVIEW
 * ================================================================
 *
 * Kenapa gagal lokasi sebelumnya bisa tidak bunyi:
 * - error lokasi baru muncul beberapa detik setelah tap user (setelah GPS timeout),
 *   sehingga play() / unmute yang baru dilakukan saat itu bisa diblokir WebView.
 * - audio yang hanya di-prime dengan muted=true tidak selalu dianggap sebagai
 *   sesi audio audible yang boleh di-unmute beberapa detik kemudian.
 * - AudioContext pada sebagian WebView bisa kembali suspended saat menunggu GPS.
 *
 * Fix:
 * 1. error.mp3 di-ARM langsung pada pointer/touch user dengan muted=false tetapi
 *    volume sangat kecil, loop=true. Jadi elemen audio SUDAH benar-benar playing
 *    di dalam trusted user gesture dan tinggal dinaikkan volumenya saat error.
 * 2. Web Audio error juga di-unlock + dijaga hidup dengan silent keeper sebagai
 *    fallback jika HTMLAudio gagal.
 * 3. Success tetap memakai jalur existing.
 * 4. Satu scanSessionId tetap maksimal satu bunyi hasil.
 *
 * Alur scanner / GPS / API / status / fitur lain TIDAK DIUBAH.
 */
let scanSessionId = 0;
const playedResultSoundSessions = new Set();

const SOUND_CACHE_VERSION = "20260908_2";
const resultAudio = {
    success: null,
    error: null
};

let lastErrorPrimeAt = 0;
let lastSuccessPrimeAt = 0;

/* ===== Web Audio fallback khusus ERROR ===== */
let errorAudioContext = null;
let errorAudioArrayBuffer = null;
let errorAudioBuffer = null;
let errorAudioFetchPromise = null;
let errorAudioDecodePromise = null;
let errorKeeperOscillator = null;
let errorKeeperGain = null;
let errorKeeperStopTimer = null;

function soundUrl(name) {
    return "sounds/" + name + ".mp3?v=" + SOUND_CACHE_VERSION;
}

function createPersistentResultAudio(src) {
    try {
        const audio = new Audio(src);
        audio.preload = "auto";
        audio.loop = false;
        audio.muted = false;
        audio.volume = 1;
        audio.load();
        return audio;
    } catch (err) {
        console.warn("Gagal menyiapkan audio:", src, err);
        return null;
    }
}

resultAudio.success = createPersistentResultAudio(soundUrl("success"));
resultAudio.error = createPersistentResultAudio(soundUrl("error"));

/*
 * Prime success existing: muted loop cukup karena sukses memang sudah bekerja.
 */
function primeSuccessAudio(audio) {
    if (!audio) return;

    try {
        if (!audio.paused && audio.muted === true) {
            return;
        }

        audio.pause();
        audio.loop = true;
        audio.muted = true;
        audio.volume = 1;
        audio.currentTime = 0;

        const p = audio.play();
        if (p && typeof p.catch === "function") {
            p.catch(err => {
                console.warn("Prime success audio ditolak browser:", err);
            });
        }
    } catch (err) {
        console.warn("Prime success audio gagal:", err);
    }
}

/*
 * PENTING UNTUK ERROR LOKASI:
 * Jangan muted=true. Audio dimulai sebagai audio audible dengan volume nyaris 0.
 * Karena play() terjadi saat trusted pointer/touch, WebView mengizinkan sesi ini.
 * Saat GPS timeout kita TIDAK perlu meminta autoplay baru, hanya naikkan volume.
 */
function armErrorHtmlAudioFromGesture() {
    const audio = resultAudio.error;
    if (!audio) return false;

    try {
        if (!audio.paused && audio.muted === false) {
            // Sudah armed. Pastikan tetap nyaris tidak terdengar.
            audio.loop = true;
            audio.volume = 0.0001;
            return true;
        }

        audio.pause();
        audio.loop = true;
        audio.muted = false;
        audio.volume = 0.0001;
        audio.currentTime = 0;

        const p = audio.play();
        if (p && typeof p.catch === "function") {
            p.catch(err => {
                console.warn("ARM error.mp3 ditolak browser:", err);
            });
        }

        return true;
    } catch (err) {
        console.warn("ARM error.mp3 gagal:", err);
        return false;
    }
}

function preloadErrorWebAudio() {
    if (errorAudioFetchPromise) {
        return errorAudioFetchPromise;
    }

    if (typeof fetch !== "function") {
        return Promise.resolve(null);
    }

    errorAudioFetchPromise = fetch(soundUrl("error"), {
        cache: "force-cache"
    })
        .then(response => {
            if (!response.ok) {
                throw new Error("HTTP " + response.status);
            }
            return response.arrayBuffer();
        })
        .then(buffer => {
            errorAudioArrayBuffer = buffer;
            return buffer;
        })
        .catch(err => {
            console.warn("Preload error.mp3 WebAudio gagal:", err);
            return null;
        });

    return errorAudioFetchPromise;
}

function ensureErrorWebAudioBuffer() {
    if (errorAudioBuffer) {
        return Promise.resolve(errorAudioBuffer);
    }

    if (errorAudioDecodePromise) {
        return errorAudioDecodePromise;
    }

    if (!errorAudioContext) {
        return Promise.resolve(null);
    }

    errorAudioDecodePromise = preloadErrorWebAudio()
        .then(arrayBuffer => {
            if (!arrayBuffer || !errorAudioContext) {
                return null;
            }

            return new Promise(resolve => {
                let finished = false;

                const done = decoded => {
                    if (finished) return;
                    finished = true;
                    if (decoded) errorAudioBuffer = decoded;
                    resolve(decoded || null);
                };

                try {
                    const copy = arrayBuffer.slice(0);
                    const decodeResult = errorAudioContext.decodeAudioData(
                        copy,
                        decoded => done(decoded),
                        () => done(null)
                    );

                    if (decodeResult && typeof decodeResult.then === "function") {
                        decodeResult
                            .then(decoded => done(decoded))
                            .catch(() => done(null));
                    }
                } catch (err) {
                    done(null);
                }
            });
        })
        .catch(() => null);

    return errorAudioDecodePromise;
}

function startErrorAudioKeeper() {
    if (!errorAudioContext || errorKeeperOscillator) {
        return;
    }

    try {
        errorKeeperOscillator = errorAudioContext.createOscillator();
        errorKeeperGain = errorAudioContext.createGain();

        // Praktis tidak terdengar, hanya menjaga audio session tetap hidup.
        errorKeeperGain.gain.value = 0.000001;
        errorKeeperOscillator.frequency.value = 30;

        errorKeeperOscillator.connect(errorKeeperGain);
        errorKeeperGain.connect(errorAudioContext.destination);
        errorKeeperOscillator.start();
    } catch (err) {
        errorKeeperOscillator = null;
        errorKeeperGain = null;
    }
}

function stopErrorAudioKeeper(delay = 0) {
    if (errorKeeperStopTimer) {
        clearTimeout(errorKeeperStopTimer);
        errorKeeperStopTimer = null;
    }

    const stopNow = () => {
        try {
            if (errorKeeperOscillator) {
                errorKeeperOscillator.stop();
            }
        } catch (e) { }

        try {
            if (errorKeeperOscillator) {
                errorKeeperOscillator.disconnect();
            }
        } catch (e) { }

        try {
            if (errorKeeperGain) {
                errorKeeperGain.disconnect();
            }
        } catch (e) { }

        errorKeeperOscillator = null;
        errorKeeperGain = null;
        errorKeeperStopTimer = null;
    };

    if (delay > 0) {
        errorKeeperStopTimer = setTimeout(stopNow, delay);
    } else {
        stopNow();
    }
}

function unlockErrorWebAudioFromUserGesture() {
    try {
        const AudioCtx = window.AudioContext || window.webkitAudioContext;
        if (!AudioCtx) {
            return false;
        }

        if (!errorAudioContext) {
            errorAudioContext = new AudioCtx();
        }

        if (errorAudioContext.state === "suspended") {
            const p = errorAudioContext.resume();
            if (p && typeof p.then === "function") {
                p.then(() => {
                    startErrorAudioKeeper();
                    ensureErrorWebAudioBuffer();
                }).catch(err => {
                    console.warn("AudioContext error gagal resume:", err);
                });
            }
        } else {
            startErrorAudioKeeper();
            ensureErrorWebAudioBuffer();
        }

        // Silent 1-frame source untuk membuka jalur output pada WebView tertentu.
        try {
            const silentBuffer = errorAudioContext.createBuffer(1, 1, 22050);
            const silentSource = errorAudioContext.createBufferSource();
            silentSource.buffer = silentBuffer;
            silentSource.connect(errorAudioContext.destination);
            silentSource.start(0);
        } catch (e) { }

        return true;
    } catch (err) {
        console.warn("Gagal menyiapkan WebAudio error:", err);
        return false;
    }
}

// iPhone/iPad tidak perlu preload error sound.
// Di iOS error cukup ditampilkan sebagai notif agar tombol Mulai Scan tidak
// pernah memicu ringtone/error sound sebelum QR benar-benar diproses.
if (!IS_IOS_DEVICE) {
    preloadErrorWebAudio();
}

function primeErrorSoundFromUserGesture() {
    // FIX IPHONE:
    // jangan arm / play / unlock jalur ERROR apa pun ketika tombol baru disentuh.
    // Pada iOS nilai volume HTMLAudio dapat diabaikan sehingga error.mp3 yang
    // seharusnya nyaris silent malah terdengar seperti ringtone dan bisa loop.
    if (IS_IOS_DEVICE) {
        stopAudioSilently(resultAudio.error);
        stopErrorAudioKeeper();
        return;
    }

    const now = Date.now();

    if ((now - lastErrorPrimeAt) < 250) {
        return;
    }

    lastErrorPrimeAt = now;

    // Android/WebView tetap memakai jalur existing.
    armErrorHtmlAudioFromGesture();
    unlockErrorWebAudioFromUserGesture();
}

function primeSuccessSoundFromUserGesture() {
    const now = Date.now();

    if ((now - lastSuccessPrimeAt) < 250) {
        return;
    }

    lastSuccessPrimeAt = now;
    primeSuccessAudio(resultAudio.success);
}

/* Dipanggil startScanner() existing. */
function primeResultSoundsFromUserGesture() {
    // iPhone hanya prime SUCCESS (muted). Jalur ERROR sama sekali tidak disentuh
    // saat user menekan Mulai Scan.
    if (IS_IOS_DEVICE) {
        primeSuccessSoundFromUserGesture();
        return;
    }

    // Android/WebView: alur existing.
    unlockErrorWebAudioFromUserGesture();
    primeSuccessSoundFromUserGesture();
}

function stopAudioSilently(audio) {
    if (!audio) return;

    try {
        audio.pause();
        audio.currentTime = 0;
        audio.loop = false;
        audio.muted = false;
        audio.volume = 1;
    } catch (e) { }
}

function playPersistentSuccessAudio() {
    const audio = resultAudio.success;
    stopAudioSilently(resultAudio.error);

    if (!audio) return false;

    try {
        audio.loop = false;
        audio.volume = 1;
        audio.currentTime = 0;
        audio.muted = false;

        if (!audio.paused) {
            return true;
        }

        const p = audio.play();
        if (p && typeof p.catch === "function") {
            p.catch(err => {
                console.warn("Playback success ditolak browser:", err);
            });
        }
        return true;
    } catch (err) {
        console.warn("Playback success gagal:", err);
        return false;
    }
}

/*
 * Jalur error utama: pakai audio yang SUDAH PLAYING sejak gesture user.
 */
function playArmedErrorHtmlAudioNow() {
    const audio = resultAudio.error;
    if (!audio) return false;

    try {
        const alreadyRunning = !audio.paused;

        audio.loop = false;
        audio.muted = false;
        audio.volume = 1;
        audio.currentTime = 0;

        if (alreadyRunning) {
            // Tidak ada play() baru setelah GPS timeout. Cukup naikkan volume.
            return true;
        }

        // Fallback bila prime ternyata berhenti sendiri.
        const p = audio.play();
        if (p && typeof p.catch === "function") {
            p.catch(err => {
                console.warn("Playback error HTMLAudio ditolak browser:", err);
            });
        }
        return true;
    } catch (err) {
        console.warn("Playback error HTMLAudio gagal:", err);
        return false;
    }
}

function playErrorWebAudioNow() {
    if (
        !errorAudioContext ||
        !errorAudioBuffer ||
        errorAudioContext.state !== "running"
    ) {
        return false;
    }

    try {
        const source = errorAudioContext.createBufferSource();
        source.buffer = errorAudioBuffer;
        source.connect(errorAudioContext.destination);
        source.start(0);
        return true;
    } catch (err) {
        console.warn("WebAudio error gagal diputar:", err);
        return false;
    }
}

function playErrorResultAudio() {
    /*
     * iPhone/iPad:
     * jangan pernah memakai HTMLAudio error yang sudah di-loop sejak tap.
     * Mainkan error lewat Web Audio hanya SAAT benar-benar terjadi error.
     */
    if (IS_IOS_DEVICE) {
        // FIX IPHONE FINAL:
        // Error di iPhone cukup lewat status + toast. Tidak ada error.mp3,
        // tidak ada WebAudio error, dan tidak ada loop/ringtone.
        // Success sound tetap boleh bekerja melalui jalur success.
        stopAudioSilently(resultAudio.error);
        stopErrorAudioKeeper();
        return false;
    }

    // Android/WebView: alur existing dipertahankan.
    // 1) Utamakan audio error yang sudah berjalan sejak tap user.
    if (resultAudio.error && !resultAudio.error.paused) {
        const ok = playArmedErrorHtmlAudioNow();
        stopAudioSilently(resultAudio.success);
        stopErrorAudioKeeper(1800);
        return ok;
    }

    // 2) Jika HTMLAudio tidak lagi running, pakai Web Audio yang dijaga hidup.
    if (playErrorWebAudioNow()) {
        stopAudioSilently(resultAudio.success);
        stopErrorAudioKeeper(1800);
        return true;
    }

    // 3) Fallback terakhir: coba HTMLAudio play biasa.
    const fallback = playArmedErrorHtmlAudioNow();
    stopAudioSilently(resultAudio.success);
    stopErrorAudioKeeper(1800);
    return fallback;
}

/* ================== Sound Result SATU KALI ================== */
function playResultSoundOnce(isSuccess, sessionId) {
    const key = String(sessionId);

    if (playedResultSoundSessions.has(key)) {
        console.log(
            "Sound result diabaikan karena sudah pernah bunyi untuk session:",
            key
        );
        return;
    }

    playedResultSoundSessions.add(key);

    if (isSuccess) {
        playPersistentSuccessAudio();
        stopErrorAudioKeeper(1800);
    } else {
        playErrorResultAudio();
    }

    if (playedResultSoundSessions.size > 40) {
        const firstKey = playedResultSoundSessions.values().next().value;
        playedResultSoundSessions.delete(firstKey);
    }
}

/*
 * ERROR di-arm pada gesture paling awal. SUCCESS tetap diprime saat click.
 */
["pointerdown", "touchstart", "mousedown"].forEach(evt => {
    btnScan.addEventListener(evt, e => {
        if (e && e.isTrusted === false) {
            return;
        }

        const text = String(btnScan.textContent || "").toLowerCase();
        const isStop =
            text.includes("stop") ||
            text.includes("hentikan") ||
            text.includes("berhenti");

        if (!isStop && !IS_IOS_DEVICE) {
            primeErrorSoundFromUserGesture();
        }
    }, true);
});

btnScan.addEventListener("click", e => {
    if (e && e.isTrusted === false) {
        return;
    }

    const text = String(btnScan.textContent || "").toLowerCase();
    const isStop =
        text.includes("stop") ||
        text.includes("hentikan") ||
        text.includes("berhenti");

    if (!isStop) {
        primeSuccessSoundFromUserGesture();

        // iPhone: jangan unlock jalur error saat baru menekan Mulai Scan.
        if (!IS_IOS_DEVICE) {
            unlockErrorWebAudioFromUserGesture();
        }
    }
}, true);

/* ================== Toast Notif - Font Awesome ================== */
function getNotifIconClass(text, type) {
    const msg = String(text || "").toLowerCase();

    if (type === "success") {
        return "fa-solid fa-circle-check";
    }

    if (
        msg.includes("device tidak sah") ||
        msg.includes("perangkat tidak sah")
    ) {
        return "fa-solid fa-mobile-screen";
    }

    if (
        msg.includes("lokasi") ||
        msg.includes("location") ||
        msg.includes("gps")
    ) {
        return "fa-solid fa-location-dot";
    }

    if (msg.includes("kamera")) {
        return "fa-solid fa-camera";
    }

    if (type === "error") {
        return "fa-solid fa-circle-exclamation";
    }

    return "fa-solid fa-circle-info";
}

function showNotif(text, type = "info") {
    const div = document.createElement('div');
    div.className = 'toast ' + type;

    const icon = document.createElement('i');
    icon.className = getNotifIconClass(text, type);
    icon.setAttribute("aria-hidden", "true");
    icon.style.marginRight = "8px";

    const span = document.createElement('span');
    span.textContent = text;

    div.appendChild(icon);
    div.appendChild(span);
    document.body.append(div);

    setTimeout(() => div.classList.add("show"), 50);
    setTimeout(() => {
        div.classList.remove("show");
        setTimeout(() => div.remove(), 400);
    }, 2500);
}

/* ================== Start Scanner ================== */
async function startScanner() {
    if (scanRetryCooldownUntil > Date.now()) return;
    stopScanner();

    // Sesi scan baru. Sound hasil sesi baru boleh bunyi satu kali.
    scanSessionId++;

    // Fallback prime. Pada click user biasa, startScanner masih berada
    // di dalam user gesture. Pada retry synthetic, prime sudah dilakukan
    // lebih dulu oleh pointerdown/touchstart user.
    primeResultSoundsFromUserGesture();

    try {
        if (!navigator.mediaDevices || !navigator.mediaDevices.getUserMedia) {
            throw new Error("getUserMedia tidak didukung browser");
        }

        if (typeof QrScanner !== "function") {
            throw new Error("QrScanner belum siap");
        }

        /*
         * PENTING IPHONE:
         * QrScanner.start() sendiri yang meminta stream kamera.
         * Jangan buka getUserMedia() manual lebih dulu karena itu membuat
         * satu tap mencoba membuka kamera dua kali pada Safari/iOS.
         */
        scanner = new QrScanner(video, res => onScanned(res));
        await scanner.start();

        statusEl.innerText = "Arahkan kamera ke QR presensi";
        btnScan.innerText = "Stop Scan";
        btnScan.style.background = "red";
    } catch (err) {
        console.error("startScanner error:", err);

        // Bersihkan scanner parsial tanpa mengubah alur/status melalui stopScanner().
        try {
            if (scanner) {
                scanner.stop();
                scanner.destroy();
            }
        } catch (e) { }
        scanner = null;

        try {
            if (video.srcObject) {
                video.srcObject.getTracks().forEach(t => t.stop());
                video.srcObject = null;
            }
        } catch (e) { }

        statusEl.innerText = "Kamera ditolak atau tidak tersedia";

        // iPhone: kegagalan membuka kamera cukup tampilkan notif.
        // Jangan bunyikan error.mp3 saat tombol Mulai Scan baru ditekan.
        if (!IS_IOS_DEVICE) {
            playResultSoundOnce(false, scanSessionId);
        }

        showNotif("Kamera ditolak atau tidak tersedia", "error");
        btnScan.innerText = "Scan Lagi";
        btnScan.style.background = "green";
    }
}

/* ================== Stop Scanner ================== */
function stopScanner() {
    try {
        if (scanner) {
            scanner.stop();

            try {
                scanner.destroy();
            } catch (e) {
                /* ignore */
            }

            scanner = null;
        }

        if (video.srcObject) {
            try {
                video.srcObject.getTracks().forEach(t => t.stop());
            } catch (e) {
                /* ignore */
            }

            video.srcObject = null;
        }
    } finally {
        statusEl.innerText = "Scan dihentikan";
    }
}

btnScan.onclick = () => {
    if (scanRetryCooldownUntil > Date.now()) return;
    if (!scanner) {
        startScanner();
    } else {
        stopScanner();
        btnScan.innerText = "Scan Lagi";
        btnScan.style.background = "green";
    }
};

function startScanRetryCooldown(seconds) {
    if (scanRetryCooldownTimer !== null) clearInterval(scanRetryCooldownTimer);
    scanRetryCooldownUntil = Date.now() + Math.ceil(seconds) * 1000;
    isProcessing = true;

    function updateCountdown() {
        const remaining = Math.max(0, Math.ceil((scanRetryCooldownUntil - Date.now()) / 1000));
        if (remaining > 0) {
            const label = `Scan Lagi (${remaining} dtk)`;
            btnScan.setAttribute("data-scan-cooldown-label", label);
            btnScan.disabled = true;
            btnScan.style.opacity = "0.6";
            btnScan.innerText = label;
            statusEl.innerText = `Tunggu ${remaining} detik sebelum bisa absen lagi.`;
            return;
        }

        clearInterval(scanRetryCooldownTimer);
        scanRetryCooldownTimer = null;
        scanRetryCooldownUntil = 0;
        const attendanceComplete = ["jamMasuk", "jamPulang"].every(id => {
            const value = document.getElementById(id).innerText.trim();
            return value && value !== "-" && value !== "Belum presensi";
        });
        btnScan.removeAttribute("data-scan-cooldown-label");
        btnScan.disabled = attendanceComplete;
        btnScan.style.opacity = attendanceComplete ? "0.5" : "1";
        btnScan.innerText = attendanceComplete ? "Presensi Lengkap" : "Scan Lagi";
        statusEl.innerText = attendanceComplete ? "Presensi Lengkap" : "Jeda selesai. Silakan tekan Scan Lagi untuk absen kembali.";
        isProcessing = false;
        if (!attendanceComplete) showNotif("Jeda selesai. Silakan scan kembali.", "info");
    }

    updateCountdown();
    if (typeof window.__arsitaResetFullscreenScanner === "function") {
        window.__arsitaResetFullscreenScanner();
    }
    scanRetryCooldownTimer = setInterval(updateCountdown, 1000);
}

/* ================== When QR scanned ================== */
async function onScanned(data) {
    if (isProcessing) return;

    isProcessing = true;

    /*
     * Simpan ID sesi sekarang.
     * Walaupun status/observer berubah berkali-kali,
     * sound session ini tetap cuma boleh satu kali.
     */
    const currentScanSessionId = scanSessionId;

    const btnScan = document.getElementById("btnScan");

    stopScanner();

    statusEl.innerHTML =
        `Mengirim presensi <span class="loading"></span>`;

    // HANYA vibrate saat QR terbaca, TIDAK ADA suara di tahap ini.
    if (navigator.vibrate) {
        navigator.vibrate(60);
    }

    let token = data;

    try {
        token = new URL(data).searchParams.get("token") || data;
    } catch (e) {
        /* token tetap memakai data asli */
    }

    let loc;

    try {
        loc = await getLocationSafe();
    } catch (e) {
        const locationMessage =
            "Gagal mengambil lokasi. Mohon aktifkan lokasi/GPS Anda dan pastikan izin lokasi diberikan, lalu tekan Scan Lagi.";

        statusEl.innerText = locationMessage;

        // Gagal lokasi memakai player persistent yang sudah di-prime saat
        // user menekan Scan. Tetap satu kali karena dikunci per session.
        playResultSoundOnce(false, currentScanSessionId);

        showNotif(locationMessage, "error");

        btnScan.innerText = "Scan Lagi";
        btnScan.style.background = "green";
        isProcessing = false;
        return;
    }

    let res;
    try {
        res = await apiPost("attendance/scan", {
            token: token,
            scan_id: Array.from(crypto.getRandomValues(new Uint8Array(16)),
                byte => byte.toString(16).padStart(2, "0")).join(""),
            lat: loc.lat,
            lng: loc.lng,
            accuracy: loc.accuracy,
            timestamp: loc.timestamp,
            provider: loc.provider
        });
    } catch (e) {
        const requestMessage = "Gagal mengirim presensi. Silakan coba kembali.";
        console.error("attendance/scan error:", e);
        statusEl.innerText = requestMessage;
        playResultSoundOnce(false, currentScanSessionId);
        showNotif(requestMessage, "error");
        btnScan.innerText = "Scan Lagi";
        btnScan.style.background = "green";
        isProcessing = false;
        return;
    }

    /*
     * HASIL PRESENSI:
     * SATU-SATUNYA pemanggilan suara hasil ada di sini.
     * playResultSoundOnce() menjamin maksimal satu kali per sesi scan.
     */
    const responseOk = Boolean(res && res.status);
    const responseMessage = res && res.message
        ? String(res.message)
        : (responseOk ? "Presensi berhasil" : "Presensi gagal");
    const retryAfter = Number(res && res.retry_after_seconds);
    const isCooldown = !responseOk && res && res.code === "SCAN_COOLDOWN" &&
        Number.isFinite(retryAfter) && retryAfter > 0;

    if (isCooldown) startScanRetryCooldown(retryAfter);

    setTimeout(() => {
        if (!isCooldown) statusEl.innerText = responseMessage;

        // SATU-SATUNYA pemanggilan suara hasil API.
        playResultSoundOnce(
            responseOk,
            currentScanSessionId
        );

        showNotif(
            isCooldown ? "Scan terlalu cepat. Tunggu hitung mundur selesai." : responseMessage,
            isCooldown ? "info" : responseOk ? "success" : "error"
        );
    }, 400);

    if (isCooldown) return;

    if (responseOk) {
        await loadAttendanceToday();

        const masukText =
            document.getElementById("jamMasuk").innerText;

        const pulangText =
            document.getElementById("jamPulang").innerText;

        if (
            masukText !== "Belum presensi" &&
            pulangText !== "Belum presensi"
        ) {
            btnScan.disabled = true;
            btnScan.style.opacity = 0.5;
            btnScan.innerText = "Presensi Lengkap";
            btnScan.style.background = "gray";

            // Sound sukses tetap hanya dari setTimeout hasil di atas.
            return;
        }

        setTimeout(() => {
            location.reload();
        }, 2000);
    }

    /* ================== Default State ================== */
    btnScan.innerText = "Scan Lagi";
    btnScan.style.background = "green";

    setTimeout(() => {
        isProcessing = false;
    }, 1200);
}

/* ================== Load Today Attendance ================== */
async function loadAttendanceToday() {
    const res = await apiGet("attendance/status_today");

    const btnScan = document.getElementById("btnScan");
    const masuk = document.getElementById("jamMasuk");
    const pulang = document.getElementById("jamPulang");

    /* ================= RESPONSE TIDAK VALID ================= */
    if (!res || res.status === false) {
        masuk.innerText = "Belum presensi";
        pulang.innerText = "Belum presensi";

        masuk.style.color = "red";
        pulang.style.color = "red";

        if (scanRetryCooldownUntil > Date.now()) return;
        btnScan.disabled = false;
        btnScan.style.opacity = 1;
        btnScan.innerText = "Mulai Scan";
        btnScan.style.background = "green";
        return;
    }

    /* ================= JAM MASUK & PULANG ================= */
    var waktuMasuk =
        res.waktu_masuk ? res.waktu_masuk : null;

    var waktuPulang =
        res.waktu_pulang ? res.waktu_pulang : null;

    masuk.innerText =
        waktuMasuk
            ? formatTime(waktuMasuk)
            : "Belum presensi";

    pulang.innerText =
        waktuPulang
            ? formatTime(waktuPulang)
            : "Belum presensi";

    masuk.style.color =
        waktuMasuk ? "green" : "red";

    pulang.style.color =
        waktuPulang ? "green" : "red";

    /* ================= LABEL SHIFT MALAM (OPSIONAL) ================= */
    const infoBox =
        document.querySelector('.info-box');

    const old =
        document.getElementById('labelShiftMalam');

    if (old) {
        old.remove();
    }

    if (
        res.shift === 'shift3' &&
        res.tanggal_presensi
    ) {
        const label =
            document.createElement('div');

        label.id = 'labelShiftMalam';
        label.style.fontSize = '12px';
        label.style.marginTop = '4px';
        label.style.color = '#555';

        label.innerText =
            'Shift malam dari ' +
            res.tanggal_presensi;

        if (infoBox) {
            infoBox.appendChild(label);
        }
    }

    /* ================= LOGIKA TOMBOL SCAN ================= */
    if (scanRetryCooldownUntil > Date.now()) return;
    if (waktuMasuk && waktuPulang) {
        btnScan.disabled = true;
        btnScan.style.opacity = 0.5;
        btnScan.innerText = "Presensi Lengkap";
        btnScan.style.background = "gray";
    } else {
        btnScan.disabled = false;
        btnScan.style.opacity = 1;
        btnScan.innerText = "Mulai Scan";
        btnScan.style.background = "green";
    }

    console.log("STATUS HARI INI =>", res);
}

/* ================== Format Jam ================== */
function formatTime(t) {
    if (!t) return "-";

    try {
        return new Date(
            t.replace(" ", "T")
        ).toLocaleTimeString(
            "id-ID",
            { hour12: false }
        );
    } catch (e) {
        return t;
    }
}

/* ================== Geolocation ================== */
async function getLocationSafe() {
    return new Promise((resolve, reject) => {
        if (!navigator.geolocation) {
            return reject(
                "Geolocation tidak didukung"
            );
        }

        navigator.geolocation.getCurrentPosition(
            pos => {
                resolve({
                    lat: pos.coords.latitude,
                    lng: pos.coords.longitude,
                    accuracy: pos.coords.accuracy,
                    timestamp:
                        Math.floor(
                            pos.timestamp / 1000
                        ),
                    provider:
                        pos.coords.accuracy <= 50
                            ? "gps"
                            : "network"
                });
            },
            err => reject(err.message),
            {
                enableHighAccuracy: true,
                timeout: 10000,
                maximumAge: 0
            }
        );
    });
}

/* load status saat halaman dibuka */
loadAttendanceToday();

/* ================== Tampilkan Nama User ================== */
const headerUser =
    document.getElementById("headerUser");

const userName =
    localStorage.getItem("user_name") || "User";

if (headerUser) {
    headerUser.innerText =
        userName;
}
