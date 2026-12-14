/* ================== DOM ================== */
const video = document.getElementById('preview');
const statusEl = document.getElementById('status');
const btnScan = document.getElementById('btnScan');

/* ================== GLOBAL ================== */
let scanner = null;
let isProcessing = false;

/* ================== Toast Notif ================== */
function showNotif(text, type = "info") {
    const div = document.createElement('div');
    div.className = 'toast ' + type;
    div.innerText = text;
    document.body.append(div);

    setTimeout(() => div.classList.add("show"), 50);
    setTimeout(() => {
        div.classList.remove("show");
        setTimeout(() => div.remove(), 400);
    }, 2500);
}

/* ================== Start Scanner ================== */
async function startScanner() {
    stopScanner();

    try {
        const stream = await navigator.mediaDevices.getUserMedia({ video: { facingMode: 'environment' } });
        video.srcObject = stream;
        video.play();

        scanner = new QrScanner(video, res => onScanned(res));
        await scanner.start();

        statusEl.innerHTML = "📷 Arahkan ke QR...";
        btnScan.innerText = "⏹ Stop Scan";
        btnScan.style.background = "red";
    } catch (err) {
        console.error("startScanner error:", err);
        showNotif("📵 Kamera ditolak atau tidak tersedia", "error");
    }
}

/* ================== Stop Scanner ================== */
function stopScanner() {
    try {
        if (scanner) {
            scanner.stop();
            // don't always destroy worker — but destroying is ok to free resources
            try { scanner.destroy(); } catch (e) { /* ignore */ }
            scanner = null;
        }
        if (video.srcObject) {
            try {
                video.srcObject.getTracks().forEach(t => t.stop());
            } catch (e) { }
            video.srcObject = null;
        }
    } finally {
        statusEl.innerText = "⛔ Scan dihentikan";
    }
}

btnScan.onclick = () => {
    if (!scanner) {
        startScanner();
    } else {
        stopScanner();
        btnScan.innerText = "▶ Scan lagi";
        btnScan.style.background = "green";
    }
};

/* ================== When QR scanned ================== */
async function onScanned(data) {
    if (isProcessing) return;
    isProcessing = true;
    const btnScan = document.getElementById("btnScan");
    stopScanner();
    statusEl.innerHTML = `⏳ Mengirim presensi <span class="loading"></span>`;
    navigator.vibrate?.(60);

    let token = data;
    try {
        token = new URL(data).searchParams.get("token") || data;
    } catch { }

    let loc;
    try {
        loc = await getLocationSafe();
    } catch (e) {
        showNotif("❌ Gagal ambil lokasi: " + e, "error");
        isProcessing = false;
        return;
    }

    const res = await apiPost("attendance/scan", {
        token: token,
        lat: loc.lat,
        lng: loc.lng,
        accuracy: loc.accuracy,
        timestamp: loc.timestamp,
        provider: loc.provider
    });

    setTimeout(() => {
        statusEl.innerText = res.status
            ? "✔ " + res.message
            : "❌ " + res.message;

        new Audio(res.status ? "sounds/success.mp3" : "sounds/error.mp3").play();
        showNotif(res.message, res.status ? "success" : "error");
    }, 400);

    if (res.status) {
        //tambahan tracking
        if (res.message && res.message.includes("masuk")) {
            localStorage.setItem("tracking", "on");
            await kirimSekarang();
        }

        if (res.message && res.message.includes("pulang")) {
            localStorage.removeItem("tracking");
        }

        await loadAttendanceToday();

        const masukText = document.getElementById("jamMasuk").innerText;
        const pulangText = document.getElementById("jamPulang").innerText;

        if (masukText !== "Belum presensi" && pulangText !== "Belum presensi") {
            btnScan.disabled = true;
            btnScan.style.opacity = 0.5;
            btnScan.innerText = "✅ Presensi Lengkap";
            btnScan.style.background = "gray";
            return; // ⬅️ penting
        }
    }

    // default state
    btnScan.innerText = "▶ Scan Lagi";
    btnScan.style.background = "green";

    setTimeout(() => isProcessing = false, 1200);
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

        btnScan.disabled = false;
        btnScan.style.opacity = 1;
        btnScan.innerText = "▶ Mulai Scan";
        btnScan.style.background = "green";
        return;
    }

    /* ================= JAM MASUK & PULANG ================= */
    var waktuMasuk = res.waktu_masuk ? res.waktu_masuk : null;
    var waktuPulang = res.waktu_pulang ? res.waktu_pulang : null;

    masuk.innerText = waktuMasuk ? formatTime(waktuMasuk) : "Belum presensi";
    pulang.innerText = waktuPulang ? formatTime(waktuPulang) : "Belum presensi";

    masuk.style.color = waktuMasuk ? "green" : "red";
    pulang.style.color = waktuPulang ? "green" : "red";

    /* ================= LABEL SHIFT MALAM (OPSIONAL) ================= */
    const infoBox = document.querySelector('.info-box');
    const old = document.getElementById('labelShiftMalam');
    if (old) old.remove();

    if (res.shift === 'shift3' && res.tanggal_presensi) {
        const label = document.createElement('div');
        label.id = 'labelShiftMalam';
        label.style.fontSize = '12px';
        label.style.marginTop = '4px';
        label.style.color = '#555';
        label.innerText = 'Shift malam dari ' + res.tanggal_presensi;
        infoBox.appendChild(label);
    }

    /* ================= LOGIKA TOMBOL SCAN ================= */
    if (waktuMasuk && waktuPulang) {
        btnScan.disabled = true;
        btnScan.style.opacity = 0.5;
        btnScan.innerText = "✅ Presensi Lengkap";
        btnScan.style.background = "gray";
    } else {
        btnScan.disabled = false;
        btnScan.style.opacity = 1;
        btnScan.innerText = "▶ Mulai Scan";
        btnScan.style.background = "green";
    }

    console.log("STATUS HARI INI =>", res);
}

/* ================== Format Jam ================== */
function formatTime(t) {
    if (!t) return "-";
    // make ISO-friendly then format
    try {
        // if t already contains space between date/time, replace with T for Safari
        return new Date(t.replace(" ", "T")).toLocaleTimeString("id-ID", { hour12: false });
    } catch (e) {
        return t;
    }
}

async function getLocationSafe() {
    return new Promise((resolve, reject) => {
        if (!navigator.geolocation) {
            return reject("Geolocation tidak didukung");
        }

        navigator.geolocation.getCurrentPosition(
            pos => {
                resolve({
                    lat: pos.coords.latitude,
                    lng: pos.coords.longitude,
                    accuracy: pos.coords.accuracy, // meter
                    timestamp: Math.floor(pos.timestamp / 1000),
                    provider: pos.coords.accuracy <= 50 ? "gps" : "network"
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

/* ================== TRACKING SYSTEM ================== */

function startTrackingLoop() {
    console.log("Tracking loop aktif...");

    async function loop() {

        if (localStorage.getItem("tracking") === "on") {
            try {
                const loc = await getLocationSafe();

                saveToBuffer(loc);

                console.log("Buffer:", new Date().toLocaleTimeString());

            } catch (e) {
                console.warn("Tracking gagal:", e);
            }
        }

        // 🔥 pakai delay dinamis (lebih stabil di mobile)
        setTimeout(loop, 60000);
    }

    loop();
}

/* ================== BUFFER ================== */
function saveToBuffer(loc) {
    let buffer = JSON.parse(localStorage.getItem("tracking_buffer") || "[]");

    buffer.push({
        lat: loc.lat,
        lng: loc.lng,
        accuracy: loc.accuracy,
        timestamp: loc.timestamp,
        provider: loc.provider
    });

    if (buffer.length > 100) buffer.shift();

    localStorage.setItem("tracking_buffer", JSON.stringify(buffer));
}

function kirimBeacon() {
    if (localStorage.getItem("tracking") !== "on") return;

    const buffer = localStorage.getItem("tracking_buffer");
    if (!buffer) return;

    navigator.sendBeacon(
        "tracking/save_batch",
        new Blob([JSON.stringify({ data: JSON.parse(buffer) })], {
            type: "application/json"
        })
    );

    console.log("Beacon dikirim");
}

/* ================== KIRIM BATCH ================== */
async function flushTracking() {
    let buffer = JSON.parse(localStorage.getItem("tracking_buffer") || "[]");

    if (buffer.length === 0) return;

    try {
        const res = await apiPost("tracking/save_batch", {
            data: buffer
        });

        if (res.status) {
            console.log("Batch terkirim:", buffer.length);
            localStorage.removeItem("tracking_buffer");
        }

    } catch (e) {
        console.warn("Gagal kirim batch:", e);
    }
}

/* ================== KIRIM LANGSUNG ================== */
async function kirimSekarang() {
    if (localStorage.getItem("tracking") !== "on") return;

    try {
        const loc = await getLocationSafe();

        await apiPost("tracking/save", {
            lat: loc.lat,
            lng: loc.lng,
            accuracy: loc.accuracy,
            timestamp: loc.timestamp,
            provider: loc.provider
        });

        console.log("Tracking instant terkirim");

    } catch (e) {
        console.warn(e);
    }
}

// tiap 3 menit kirim batch
setInterval(flushTracking, 180000);

// saat tab aktif
document.addEventListener("visibilitychange", () => {
    if (document.visibilityState === "visible") {
        flushTracking();
        kirimSekarang();
        kirimBeacon();
    }
});

// saat balik ke app
window.addEventListener("focus", () => {
    kirimSekarang();
});

// saat koneksi kembali
window.addEventListener("online", () => {
    flushTracking();
    kirimSekarang();
});

// 🔥 simpan sebelum tab ditutup / pindah
window.addEventListener("beforeunload", () => {
    flushTracking();
});
/* load status saat halaman dibuka */
loadAttendanceToday();
startTrackingLoop();

/* ================== Tampilkan Nama User ================== */
const headerUser = document.getElementById("headerUser");
const userName = localStorage.getItem("user_name") || "User";
headerUser.innerText = "👤 " + userName;

/* ================== TRACKING LOKASI ================== */

