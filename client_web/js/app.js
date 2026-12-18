// app.js - helper utama API + device id + auth
// Same origin as the page, under whatever folder serves the app (any folder name, or none),
// so one build works on every server. Never point a dev copy at production by hardcoding a host.
const API_BASE = (function () {
  const i = location.pathname.indexOf("/client_web/");
  return (i >= 0 ? location.pathname.slice(0, i) : "") + "/index.php/api/";
})();

function saveToken(t) {
  localStorage.setItem("jwt", t);
}
function getToken() {
  return localStorage.getItem("jwt");
}
function saveProfileCompletionNotice(fields) {
  try {
    const missing = ["tipe_pegawai_id", "jeniskelamin"].filter(
      field => Array.isArray(fields) && fields.includes(field)
    );
    if (missing.length) sessionStorage.setItem("profile_completion_notice", JSON.stringify(missing));
    else sessionStorage.removeItem("profile_completion_notice");
  } catch (error) {
    console.warn("Pengingat profil tidak dapat disimpan.");
  }
}
function logout() {
  localStorage.removeItem("jwt");
  localStorage.removeItem("profile_photo_url");
  saveProfileCompletionNotice([]);
  location.href = "index.html";
}
async function confirmLogout() {
  const result = await Swal.fire({
    title: "Konfirmasi Logout",
    text: "Anda akan keluar dari akun ini.",
    iconHtml: '<i class="fa-solid fa-right-from-bracket" aria-hidden="true"></i>',
    iconColor: "#7a3b12",
    showCancelButton: true,
    confirmButtonText: "Ya, Logout",
    cancelButtonText: "Batal",
    reverseButtons: true,
    buttonsStyling: false,
    customClass: {
      container: "arsita-logout-swal-container",
      popup: "arsita-menu-swal",
      title: "arsita-logout-swal-title",
      icon: "arsita-logout-swal-icon",
      confirmButton: "arsita-swal-confirm",
      cancelButton: "arsita-swal-cancel"
    }
  });
  return result.isConfirmed;
}

function requireToken() {
  const token = getToken();
  if (!token) {
    Swal.fire({
      icon: "warning",
      title: "Session habis",
      text: "Silakan login ulang"
    }).then(() => {
      location.href = "index.html";
    });
    return null;
  }
  return token;
}

// ================= Device ID =================
function getDeviceId() {
  let id = localStorage.getItem("device_id");
  if (!id) {
    try {
      if (window.crypto && crypto.randomUUID) id = crypto.randomUUID();
      else
        id =
          "d-" +
          Date.now().toString(36) +
          "-" +
          Math.random().toString(36).slice(2, 10);
      localStorage.setItem("device_id", id);
    } catch (e) {
      id =
        "d-" +
        Date.now().toString(36) +
        "-" +
        Math.random().toString(36).slice(2, 10);
      localStorage.setItem("device_id", id);
    }
  }
  return id;
}

// ================= PIN LOGIN =================
async function login_pin(pin) {
  const device_id = getDeviceId();

  try {
    const res = await fetch(API_BASE + "auth/login_pin", {
      method: "POST",
      headers: { "Content-Type": "application/json" },
      body: JSON.stringify({ pin, device_id })
    });

    const j = await res.json();

    if (j.status) {
      saveToken(j.token);
      localStorage.setItem("user_name", j.user.fullname, j.user.nip);
      if (j.user.photo_url) localStorage.setItem("profile_photo_url", j.user.photo_url);
      else localStorage.removeItem("profile_photo_url");
      saveProfileCompletionNotice(j.profile_missing_fields);

      Swal.fire({
        icon: "success",
        title: "Login Berhasil",
        text: "Selamat datang 👋",
        timer: 1200,
        showConfirmButton: false
      }).then(() => {
        location.href = "scan.html";
      });

    } else {
      Swal.fire({
        icon: "error",
        title: "Login Gagal",
        text: j.message || "PIN salah"
      });
    }
  } catch (e) {
    console.error("login_pin fetch error:", e);
    Swal.fire({
      icon: "error",
      title: "Gagal",
      text: "Gagal terhubung ke server (login)"
    });
  }
}

// ================= API Helpers =================
async function apiPost(path, body) {
  const token = getToken();
  if (!token) {
    logout();
    return { status: false, message: "Unauthorized" };
  }

  try {
    const r = await fetch(API_BASE + path, {
      method: "POST",
      headers: {
        "Content-Type": "application/json",
        Authorization: "Bearer " + token,
        ...(path === "attendance/scan" ? { "X-Device-Id": getDeviceId() } : {})
      },
      body: JSON.stringify(body)
    });

    if (r.status === 401) {
      logout();
      return { status: false, message: "Unauthorized" };
    }

    if (!r.ok && path === "attendance/scan" && (r.status === 409 || r.status === 403 || r.status === 400)) {
      return await r.json();
    }

    if (!r.ok) {
      Swal.fire("Server Error", "HTTP " + r.status, "error");
      return { status: false };
    }

    return await r.json();
  } catch (e) {
    Swal.fire("Koneksi Gagal", "Tidak dapat terhubung ke server", "error");
    return { status: false };
  }
}


async function apiGet(path) {
  const token = getToken();
  if (!token) {
    logout();
    return null;
  }

  try {
    const r = await fetch(API_BASE + path, {
      headers: {
        Authorization: "Bearer " + token
      }
    });

    if (r.status === 401) {
      logout();
      return null;
    }

    if (!r.ok) {
      Swal.fire("Error", "HTTP " + r.status, "error");
      return null;
    }

    return await r.json();
  } catch (e) {
    Swal.fire("Koneksi Bermasalah", "Gagal mengambil data", "error");
    return null;
  }
}
