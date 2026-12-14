(function () {
    "use strict";

    const fields = [
        { name: "nama", label: "Nama dengan Gelar", required: true, maxLength: 255, autocomplete: "nickname" },
        { name: "nama_asli", label: "Nama tanpa Gelar", maxLength: 255, autocomplete: "name" },
        { name: "tgllahir", label: "Tanggal Lahir", type: "date", autocomplete: "bday" },
        { name: "jeniskelamin", label: "Jenis Kelamin", options: [["L", "Laki-laki"], ["P", "Perempuan"]] },
        { name: "email", label: "Email", type: "email", maxLength: 254, autocomplete: "email" },
        { name: "telpon", label: "Telepon", type: "tel", maxLength: 30, autocomplete: "tel" },
        { name: "nik", label: "NIK", maxLength: 16, autocomplete: "off" },
        { name: "jabatan", label: "Jabatan", maxLength: 255 },
        { name: "nip", label: "NIP", maxLength: 50 },
        { name: "divisiid", label: "Divisi", optionSource: "divisi", optionValue: "divisiid", optionLabel: "namadiv" },
        { name: "status_pegawai", label: "Status Pegawai", optionSource: "status_pegawai" },
        { name: "tipe_pegawai_id", label: "Tipe Pegawai", optionSource: "tipe_pegawai", optionValue: "tipe_pegawai_id", optionLabel: "ket_tipe_pegawai" }
    ];
    const sipFields = [
        { name: "nomor_sip", label: "Nomor SIP", maxLength: 100 },
        { name: "sip_berlaku_sampai", label: "Tanggal Kedaluwarsa", type: "date" }
    ];
    const sipTypeIds = new Set([1, 2, 8, 9, 10, 11, 12, 13, 14, 15, 16, 17]);
    const ACCOUNT_API_BASE = "../index.php/api/";

    let ui = null;
    let activeView = null;
    let returnFocus = null;
    let loading = false;
    let saving = false;
    let loadGeneration = 0;
    let resetFromAccount = false;
    let requiresSip = false;
    let sipAvailable = false;
    let sipSourceSimrs = false;
    let sipSimrsAvailable = false;
    let sipExpected = null;
    let sipBaseline = "";
    let sipSaving = false;
    let sipReloadRequired = false;
    let photoBusy = false;
    let cropState = null;
    let photoDraft = null;
    let photoDraftUrl = null;
    let persistedPhotoUrl = null;

    function node(tag, className, text) {
        const element = document.createElement(tag);
        if (className) element.className = className;
        if (text !== undefined) element.textContent = text;
        return element;
    }

    function button(text, className, handler) {
        const element = node("button", className, text);
        element.type = "button";
        element.addEventListener("click", handler);
        return element;
    }

    function icon(className) {
        const element = node("i", className);
        element.setAttribute("aria-hidden", "true");
        return element;
    }

    function dialog(id, title, description, edit) {
        const overlay = node("div", "arsita-account-overlay");
        overlay.id = id;
        overlay.hidden = true;
        const panel = node("section", "arsita-account-dialog" + (edit ? " arsita-account-dialog--edit" : ""));
        panel.setAttribute("role", "dialog");
        panel.setAttribute("aria-modal", "true");
        panel.setAttribute("aria-labelledby", id + "Title");
        panel.setAttribute("aria-describedby", id + "Description");
        panel.tabIndex = -1;
        const header = node("div", "arsita-account-header");
        const heading = node("div", "arsita-account-heading");
        const titleElement = node("h2", "", title);
        titleElement.id = id + "Title";
        const descriptionElement = node("p", "arsita-account-description", description);
        descriptionElement.id = id + "Description";
        heading.append(titleElement, descriptionElement);
        const close = button("\u00d7", "arsita-account-close", closeAccount);
        close.setAttribute("aria-label", "Tutup " + title);
        header.append(heading, close);
        panel.append(header);
        overlay.append(panel);
        overlay.addEventListener("click", function (event) {
            if (event.target === overlay) closeAccount();
        });
        document.body.append(overlay);
        return { overlay, panel, close };
    }

    function createCropUi() {
        const overlay = node("div", "arsita-account-overlay arsita-photo-crop-overlay");
        overlay.id = "arsitaPhotoCrop";
        overlay.hidden = true;
        const panel = node("section", "arsita-photo-crop-dialog");
        panel.setAttribute("role", "dialog");
        panel.setAttribute("aria-modal", "true");
        panel.setAttribute("aria-labelledby", "arsitaPhotoCropTitle");
        const header = node("div", "arsita-photo-crop-header");
        const title = node("h2", "", "Atur Foto Profil");
        title.id = "arsitaPhotoCropTitle";
        const close = button("\u00d7", "arsita-account-close", cancelPhotoCrop);
        close.setAttribute("aria-label", "Tutup crop foto");
        header.append(title, close);
        const canvas = node("canvas", "arsita-photo-crop-canvas");
        canvas.width = 320;
        canvas.height = 320;
        canvas.setAttribute("aria-label", "Geser foto untuk mengatur crop persegi");
        const hint = node("p", "arsita-photo-crop-hint", "Geser foto untuk mengatur posisi. Cubit untuk zoom; tarik slider sampai paling kiri untuk menampilkan seluruh foto.");
        const zoomLabel = node("label", "arsita-photo-crop-zoom-label", "Zoom");
        const zoom = node("input", "arsita-photo-crop-zoom");
        zoom.type = "range";
        zoom.min = "0.1";
        zoom.max = "3";
        zoom.step = "0.01";
        zoom.value = "1";
        zoomLabel.append(zoom);
        const error = node("p", "arsita-photo-crop-error");
        error.setAttribute("role", "alert");
        const footer = node("div", "arsita-photo-crop-footer");
        const apply = button("Pakai Foto", "arsita-account-primary", applyPhotoCrop);
        footer.append(apply);
        panel.append(header, canvas, hint, zoomLabel, error, footer);
        overlay.append(panel);
        overlay.addEventListener("click", function (event) {
            if (event.target === overlay) cancelPhotoCrop();
        });
        document.body.append(overlay);
        zoom.addEventListener("input", function () {
            if (!cropState) return;
            cropState.zoom = Number(zoom.value);
            drawPhotoCrop();
        });
        canvas.addEventListener("pointerdown", startCropDrag);
        canvas.addEventListener("pointermove", moveCropDrag);
        canvas.addEventListener("pointerup", endCropDrag);
        canvas.addEventListener("pointercancel", endCropDrag);
        return { overlay, canvas, zoom, error, apply, close };
    }

    function action(title, description, className, handler, logoutAction) {
        const element = button("", "arsita-account-action" + (logoutAction ? " arsita-account-action--logout" : ""), handler);
        const copy = node("span", "arsita-account-action-copy");
        copy.append(node("span", "", title), node("small", "", description));
        element.append(icon(className), copy, icon("fa-solid fa-chevron-right"));
        return element;
    }

    function switchTab(name) {
        if (!ui || (name !== "data" && name !== "photo")) return;
        ui.activeTab = name;
        ui.dataTab.setAttribute("aria-selected", String(name === "data"));
        ui.photoTab.setAttribute("aria-selected", String(name === "photo"));
        ui.dataTab.tabIndex = name === "data" ? 0 : -1;
        ui.photoTab.tabIndex = name === "photo" ? 0 : -1;
        ui.dataPanel.hidden = name !== "data";
        ui.photoPanel.hidden = name !== "photo";
        ui.save.hidden = name !== "data";
    }

    function createUi() {
        if (ui) return;
        const menu = dialog("arsitaAccountMenu", "Pengaturan Akun", "Kelola profil dan keamanan akun Anda.", false);
        const menuBody = node("div", "arsita-account-menu-body");
        const name = node("span", "arsita-account-name");
        const editButton = action("Edit Profil", "Perbarui data diri dan kepegawaian", "fa-solid fa-user-pen", openEdit);
        editButton.id = "arsitaAccountEditButton";
        const resetButton = action("Reset PIN", "Ubah PIN untuk masuk ke aplikasi", "fa-solid fa-key", openReset);
        resetButton.id = "arsitaAccountResetButton";
        const simrsButton = action("Akses SIMRS", "Pindai QR untuk masuk ke SIMRS", "fa-solid fa-qrcode", function () {
            window.location.href = "scan_simrs.html";
        });
        simrsButton.id = "arsitaAccountSimrsButton";
        const logoutButton = action("Logout", "Keluar dari akun Anda", "fa-solid fa-right-from-bracket", function () {
            confirmLogout().then(function (confirmed) {
                if (!confirmed) return;
                closeAccount();
                logout();
            });
        }, true);
        logoutButton.id = "arsitaAccountLogoutButton";
        menuBody.append(name, editButton, resetButton, simrsButton, logoutButton);
        menu.panel.append(menuBody);

        const edit = dialog("arsitaAccountEdit", "Edit Profil", "Perbarui data diri dan kepegawaian Anda.", true);
        const scrollTopButton = button("", "arsita-account-scroll-top", function () {
            if (ui) ui.content.scrollTo({ top: 0, behavior: "smooth" });
        });
        scrollTopButton.append(icon("fa-solid fa-arrow-up"));
        scrollTopButton.setAttribute("aria-label", "Kembali ke atas");
        scrollTopButton.title = "Kembali ke atas";
        edit.close.parentNode.insertBefore(scrollTopButton, edit.close);
        const form = node("form", "arsita-account-form");
        form.id = "arsitaAccountForm";
        const content = node("div", "arsita-account-form-content");
        const tabs = node("div", "arsita-account-tabs");
        tabs.setAttribute("role", "tablist");
        tabs.setAttribute("aria-label", "Pengaturan profil");
        const dataTab = button("Data Diri", "arsita-account-tab", function () { switchTab("data"); });
        dataTab.id = "arsitaAccountDataTab";
        dataTab.setAttribute("role", "tab");
        dataTab.setAttribute("aria-controls", "arsitaAccountDataPanel");
        const photoTab = button("Foto Profil", "arsita-account-tab", function () { switchTab("photo"); });
        photoTab.id = "arsitaAccountPhotoTab";
        photoTab.setAttribute("role", "tab");
        photoTab.setAttribute("aria-controls", "arsitaAccountPhotoPanel");
        tabs.append(dataTab, photoTab);

        const dataPanel = node("section", "arsita-account-tab-panel");
        dataPanel.id = "arsitaAccountDataPanel";
        dataPanel.setAttribute("role", "tabpanel");
        dataPanel.setAttribute("aria-labelledby", dataTab.id);
        dataPanel.tabIndex = 0;

        const photoPanel = node("section", "arsita-account-tab-panel");
        photoPanel.id = "arsitaAccountPhotoPanel";
        photoPanel.setAttribute("role", "tabpanel");
        photoPanel.setAttribute("aria-labelledby", photoTab.id);
        photoPanel.tabIndex = 0;

        const photoEditor = node("section", "arsita-account-photo-editor");
        photoEditor.setAttribute("aria-label", "Foto profil");
        const photoPreview = node("img", "arsita-account-photo-preview");
        photoPreview.alt = "Foto profil";
        const photoCopy = node("div", "arsita-account-photo-copy");
        photoCopy.append(
            node("strong", "", "Foto Profil"),
            node("span", "", "Unggah foto atau ambil selfie, atur crop, lalu tekan Simpan Foto. Foto disimpan terpisah dari data profil (maksimal 200 KB).")
        );
        const photoActions = node("div", "arsita-account-photo-actions");
        const photoInput = node("input", "arsita-account-photo-input");
        photoInput.type = "file";
        photoInput.accept = "image/jpeg,image/png,image/webp";
        photoInput.setAttribute("capture", "user");
        photoInput.setAttribute("aria-label", "Pilih foto atau ambil selfie");
        photoInput.hidden = true;
        const photoUpload = button("Unggah / Ambil Selfie", "arsita-account-secondary", function () {
            photoInput.click();
        });
        const photoSave = button("Simpan Foto", "arsita-account-primary", saveProfilePhoto);
        photoSave.id = "arsitaAccountPhotoSave";
        photoSave.hidden = true;
        const photoCancel = button("Batal", "arsita-account-secondary", discardPhotoDraft);
        photoCancel.id = "arsitaAccountPhotoCancel";
        photoCancel.hidden = true;
        const photoRemove = button("Hapus Foto", "arsita-account-photo-remove", removeProfilePhoto);
        photoRemove.hidden = true;
        photoActions.append(photoUpload, photoSave, photoCancel, photoRemove, photoInput);
        photoEditor.append(photoPreview, photoCopy, photoActions);
        const photoNotice = node("div", "arsita-account-notice");
        photoNotice.id = "arsitaAccountPhotoNotice";
        photoNotice.setAttribute("role", "status");
        photoNotice.setAttribute("aria-live", "polite");
        const notice = node("div", "arsita-account-notice");
        notice.id = "arsitaAccountNotice";
        notice.setAttribute("role", "status");
        notice.setAttribute("aria-live", "polite");
        const retry = button("Muat Ulang", "arsita-account-retry", loadProfile);
        retry.id = "arsitaAccountRetry";
        retry.hidden = true;
        photoPanel.append(photoEditor, photoNotice);
        dataPanel.append(notice, retry);
        content.append(tabs, dataPanel, photoPanel);
        const controls = {};
        let sipSection;
        let sipNotice;
        let sipDescription;
        let sipSave;
        let sipReload;
        let nikNotice;
        [
            { title: "Data Diri", items: fields.slice(0, 7) },
            { title: "Data Kepegawaian", items: fields.slice(7) },
            { title: "SIP", items: sipFields, sip: true }
        ].forEach(function (group) {
            const section = node("fieldset");
            section.append(node("legend", "", group.title));
            if (group.sip) {
                section.id = "arsitaAccountSip";
                section.className = "arsita-account-sip";
                section.hidden = true;
                sipSection = section;
                sipDescription = node("p", "arsita-account-sip-description", "Surat Izin Praktik");
                section.append(sipDescription);
                sipNotice = node("p", "arsita-account-sip-unavailable", "Data SIP belum tersedia. Hubungi admin.");
                sipNotice.id = "arsitaAccountSipNotice";
                sipNotice.setAttribute("role", "status");
                sipNotice.setAttribute("aria-live", "polite");
                sipNotice.hidden = true;
                section.append(sipNotice);
            }
            const grid = node("div", "arsita-account-grid");
            group.items.forEach(function (field) {
                const wrap = node("div", "arsita-account-field");
                const label = node("label", "", field.label + (field.required ? " *" : ""));
                const control = node(field.options || field.optionSource ? "select" : "input");
                control.id = "account-field-" + field.name;
                control.name = field.name;
                label.htmlFor = control.id;
                control.required = Boolean(field.required);
                if (group.sip) control.disabled = true;
                if (control.tagName === "INPUT") {
                    control.type = field.type || "text";
                    if (field.maxLength) control.maxLength = field.maxLength;
                    if (field.autocomplete) control.autocomplete = field.autocomplete;
                    if (field.name === "nik") {
                        control.inputMode = "numeric";
                        control.title = "NIK disimpan bersama data diri.";
                    }
                    if (field.name === "tgllahir") {
                        const today = new Date();
                        control.max = today.getFullYear() + "-" + String(today.getMonth() + 1).padStart(2, "0") + "-" + String(today.getDate()).padStart(2, "0");
                    }
                } else {
                    populateOptions(control, field, {});
                }
                controls[field.name] = control;
                control.addEventListener("input", function () { control.setCustomValidity(""); });
                wrap.append(label, control);
                if (field.name === "nik") {
                    nikNotice = node("p", "arsita-account-field-hint", "Isi 16 digit angka atau kosongkan, lalu tekan Simpan Data.");
                    nikNotice.id = "arsitaAccountNikNotice";
                    control.setAttribute("aria-describedby", nikNotice.id);
                    wrap.append(nikNotice);
                }
                grid.append(wrap);
            });
            section.append(grid);
            if (group.sip) {
                const actions = node("div", "arsita-account-sip-actions");
                sipSave = button("Simpan Nomor SIP", "arsita-account-secondary", saveSimrsSip);
                sipSave.id = "arsitaAccountSipSave";
                sipSave.hidden = true;
                sipReload = button("Muat Ulang Profil", "arsita-account-secondary", loadProfile);
                sipReload.id = "arsitaAccountSipReload";
                sipReload.hidden = true;
                actions.append(sipSave, sipReload);
                section.append(actions);
            }
            dataPanel.append(section);
        });
        const footer = node("div", "arsita-account-footer");
        const back = button("Kembali", "arsita-account-secondary", showMenu);
        const save = node("button", "arsita-account-primary", "Simpan Data");
        save.id = "arsitaAccountSave";
        save.type = "submit";
        footer.append(back, save);
        form.append(content, footer);
        form.addEventListener("submit", saveProfile);
        edit.panel.append(form);
        ui = { menu, name, editButton, edit, form, notice, photoNotice, retry, controls, back, save, content, tabs, dataTab, photoTab, dataPanel, photoPanel, activeTab: "data", nikNotice, sipSection, sipNotice, sipDescription, sipSave, sipReload, photoPreview, photoInput, photoUpload, photoSave, photoCancel, photoRemove, crop: createCropUi() };
        switchTab("data");
        controls.tipe_pegawai_id.addEventListener("change", setBusy);
        initializeSearchableSelects();
        photoInput.addEventListener("change", handlePhotoSelection);

        const reset = document.getElementById("popupResetPIN");
        const resetClose = document.getElementById("closeResetPIN");
        if (resetClose) resetClose.addEventListener("click", returnFromReset);
        if (reset) reset.addEventListener("click", function (event) {
            if (event.target === reset) returnFromReset();
        });
        document.addEventListener("keydown", handleKeyboard);
    }

    function populateOptions(control, field, options, preferredValue) {
        control.replaceChildren();
        const blank = node("option", "", "-- Pilih " + field.label + " --");
        blank.value = "";
        control.append(blank);
        const rows = field.options || (Array.isArray(options[field.optionSource]) ? options[field.optionSource] : []);
        const seenValues = new Set();
        const optionsByLabel = new Map();
        const preferred = preferredValue === null || preferredValue === undefined ? "" : String(preferredValue);
        rows.forEach(function (row) {
            const value = field.options ? row[0] : field.optionValue ? row[field.optionValue] : row;
            const label = field.options ? row[1] : field.optionLabel ? row[field.optionLabel] : row;
            if (value === null || value === undefined || String(value) === "") return;
            const optionValue = String(value);
            const optionLabel = String(label === null || label === undefined ? value : label).trim();
            if (seenValues.has(optionValue)) return;

            const labelKey = optionLabel.replace(/\s+/g, " ").toLocaleLowerCase();
            const existing = optionsByLabel.get(labelKey);
            if (existing) {
                if (optionValue === preferred && existing.value !== preferred) {
                    const replacement = node("option", "", optionLabel);
                    replacement.value = optionValue;
                    existing.replaceWith(replacement);
                    seenValues.delete(existing.value);
                    seenValues.add(optionValue);
                    optionsByLabel.set(labelKey, replacement);
                }
                return;
            }

            const option = node("option", "", optionLabel);
            option.value = optionValue;
            control.append(option);
            seenValues.add(optionValue);
            optionsByLabel.set(labelKey, option);
        });
    }

    function initializeSearchableSelects() {
        if (!window.jQuery || !window.jQuery.fn || !window.jQuery.fn.select2) {
            console.error("Select2 tidak tersedia; dropdown profil tidak dapat diaktifkan pencariannya.");
            return;
        }

        ["divisiid", "status_pegawai", "tipe_pegawai_id"].forEach(function (name) {
            const field = fields.find(function (item) { return item.name === name; });
            window.jQuery(ui.controls[name]).select2({
                width: "100%",
                dropdownParent: window.jQuery(ui.edit.overlay),
                placeholder: "-- Pilih " + field.label + " --",
                allowClear: true,
                language: "id",
                minimumResultsForSearch: 0
            });
        });
    }

    function setHeaderPhoto(url) {
        const image = document.getElementById("headerUserPhoto");
        const iconElement = document.getElementById("headerUserIcon");
        if (!image) return;
        image.onerror = function () {
            image.hidden = true;
            if (iconElement) iconElement.hidden = false;
        };
        image.onload = function () {
            image.hidden = false;
            if (iconElement) iconElement.hidden = true;
        };
        image.src = url || "";
    }

    function setProfilePhoto(url, hasCustomPhoto) {
        if (!url) return;
        persistedPhotoUrl = url;
        if (ui) {
            if (!photoDraftUrl) ui.photoPreview.src = url;
            ui.photoRemove.hidden = !hasCustomPhoto;
        }
        setHeaderPhoto(url);
        localStorage.setItem("profile_photo_url", url);
    }

    function clampCropCenter() {
        if (!cropState) return;
        const side = Math.min(cropState.image.naturalWidth, cropState.image.naturalHeight) / cropState.zoom;
        if (side >= Math.min(cropState.image.naturalWidth, cropState.image.naturalHeight)) {
            cropState.centerX = cropState.image.naturalWidth / 2;
            cropState.centerY = cropState.image.naturalHeight / 2;
            return;
        }
        const half = side / 2;
        cropState.centerX = Math.max(half, Math.min(cropState.image.naturalWidth - half, cropState.centerX));
        cropState.centerY = Math.max(half, Math.min(cropState.image.naturalHeight - half, cropState.centerY));
    }

    function drawPhotoCrop() {
        if (!cropState || !ui) return;
        clampCropCenter();
        const side = Math.min(cropState.image.naturalWidth, cropState.image.naturalHeight) / cropState.zoom;
        const context = ui.crop.canvas.getContext("2d");
        context.clearRect(0, 0, ui.crop.canvas.width, ui.crop.canvas.height);
        context.fillStyle = "#f5eee8";
        context.fillRect(0, 0, ui.crop.canvas.width, ui.crop.canvas.height);
        context.drawImage(
            cropState.image,
            cropState.centerX - side / 2,
            cropState.centerY - side / 2,
            side,
            side,
            0,
            0,
            ui.crop.canvas.width,
            ui.crop.canvas.height
        );
    }

    function startCropDrag(event) {
        if (!cropState || photoBusy) return;
        cropState.pointers.set(event.pointerId, { x: event.clientX, y: event.clientY });
        ui.crop.canvas.setPointerCapture(event.pointerId);
        if (cropState.pointers.size === 2) {
            const points = Array.from(cropState.pointers.values());
            cropState.pinchDistance = Math.hypot(points[1].x - points[0].x, points[1].y - points[0].y);
            cropState.pinchZoom = cropState.zoom;
            cropState.drag = null;
            return;
        }
        cropState.drag = { pointerId: event.pointerId, x: event.clientX, y: event.clientY };
        ui.crop.canvas.classList.add("is-dragging");
    }

    function moveCropDrag(event) {
        if (!cropState || photoBusy || !cropState.pointers.has(event.pointerId)) return;
        cropState.pointers.set(event.pointerId, { x: event.clientX, y: event.clientY });
        if (cropState.pointers.size >= 2 && cropState.pinchDistance > 0) {
            const points = Array.from(cropState.pointers.values());
            const distance = Math.hypot(points[1].x - points[0].x, points[1].y - points[0].y);
            cropState.zoom = Math.max(
                cropState.minZoom,
                Math.min(3, cropState.pinchZoom * distance / cropState.pinchDistance)
            );
            ui.crop.zoom.value = String(cropState.zoom);
            drawPhotoCrop();
            return;
        }
        if (!cropState.drag || cropState.drag.pointerId !== event.pointerId) return;
        const bounds = ui.crop.canvas.getBoundingClientRect();
        const side = Math.min(cropState.image.naturalWidth, cropState.image.naturalHeight) / cropState.zoom;
        cropState.centerX -= (event.clientX - cropState.drag.x) * side / bounds.width;
        cropState.centerY -= (event.clientY - cropState.drag.y) * side / bounds.height;
        cropState.drag.x = event.clientX;
        cropState.drag.y = event.clientY;
        drawPhotoCrop();
    }

    function endCropDrag(event) {
        if (!cropState || !cropState.pointers.has(event.pointerId)) return;
        cropState.pointers.delete(event.pointerId);
        cropState.pinchDistance = null;
        cropState.pinchZoom = null;
        ui.crop.canvas.classList.remove("is-dragging");
        if (cropState.pointers.size === 1) {
            const remaining = Array.from(cropState.pointers.entries())[0];
            cropState.drag = { pointerId: remaining[0], x: remaining[1].x, y: remaining[1].y };
            ui.crop.canvas.classList.add("is-dragging");
        } else {
            cropState.drag = null;
        }
    }

    function handlePhotoSelection() {
        if (loading || saving || sipSaving || photoBusy) return;
        const file = ui.photoInput.files && ui.photoInput.files[0];
        ui.photoInput.value = "";
        if (!file) return;
        if (!/^image\/(jpeg|png|webp)$/i.test(file.type)) {
            setNotice("Pilih file JPG, PNG, atau WebP.", "error");
            return;
        }
        if (file.size > 12582912) {
            setNotice("Ukuran foto sumber maksimal 12 MB. Hasil crop akan dikompres maksimal 200 KB.", "error");
            return;
        }

        const generation = loadGeneration;
        const imageUrl = URL.createObjectURL(file);
        const image = new Image();
        image.onload = function () {
            URL.revokeObjectURL(imageUrl);
            if (activeView !== "edit" || generation !== loadGeneration) return;
            if (!image.naturalWidth || !image.naturalHeight) {
                setNotice("Foto tidak dapat dibaca. Pilih gambar lain.", "error");
                return;
            }
            const minZoom = Math.max(
                0.1,
                Math.min(image.naturalWidth, image.naturalHeight) / Math.max(image.naturalWidth, image.naturalHeight)
            );
            cropState = {
                image,
                minZoom,
                zoom: minZoom,
                centerX: image.naturalWidth / 2,
                centerY: image.naturalHeight / 2,
                drag: null,
                pointers: new Map(),
                pinchDistance: null,
                pinchZoom: null
            };
            ui.crop.zoom.min = String(minZoom);
            ui.crop.zoom.value = String(minZoom);
            ui.crop.error.textContent = "";
            drawPhotoCrop();
            ui.crop.overlay.hidden = false;
            ui.crop.apply.focus();
        };
        image.onerror = function () {
            URL.revokeObjectURL(imageUrl);
            if (activeView !== "edit" || generation !== loadGeneration) return;
            setNotice("Foto tidak dapat dibaca. Pilih gambar lain.", "error");
        };
        image.src = imageUrl;
    }

    function encodePhotoBlob(size, quality) {
        return new Promise(function (resolve, reject) {
            const sourceSide = Math.min(cropState.image.naturalWidth, cropState.image.naturalHeight) / cropState.zoom;
            const output = document.createElement("canvas");
            output.width = size;
            output.height = size;
            const context = output.getContext("2d");
            context.fillStyle = "#f5eee8";
            context.fillRect(0, 0, size, size);
            context.drawImage(
                cropState.image,
                cropState.centerX - sourceSide / 2,
                cropState.centerY - sourceSide / 2,
                sourceSide,
                sourceSide,
                0,
                0,
                size,
                size
            );
            output.toBlob(function (blob) {
                if (blob) resolve(blob);
                else reject(new Error("Browser gagal mengolah foto."));
            }, "image/jpeg", quality);
        });
    }

    async function createPhotoBlob() {
        for (const size of [512, 384, 320, 256, 192]) {
            for (const quality of [0.82, 0.72, 0.62, 0.52]) {
                const blob = await encodePhotoBlob(size, quality);
                if (blob.size <= 204800) return blob;
            }
        }
        throw new Error("Foto tidak dapat dikompres di bawah 200 KB. Coba foto lain.");
    }

    async function applyPhotoCrop() {
        if (!cropState || loading || saving || sipSaving || photoBusy) return;
        photoBusy = true;
        ui.crop.apply.disabled = true;
        ui.crop.close.disabled = true;
        ui.crop.zoom.disabled = true;
        ui.crop.apply.textContent = "Menyiapkan...";
        setBusy();
        setPhotoNotice("Menyiapkan foto...");
        try {
            const blob = await createPhotoBlob();
            if (photoDraftUrl) URL.revokeObjectURL(photoDraftUrl);
            photoDraft = blob;
            photoDraftUrl = URL.createObjectURL(blob);
            ui.photoPreview.src = photoDraftUrl;
            ui.photoSave.hidden = false;
            ui.photoCancel.hidden = false;
            ui.crop.overlay.hidden = true;
            cropState = null;
            setPhotoNotice("Foto belum disimpan. Tekan Simpan Foto untuk menyimpan.", "info");
            ui.photoSave.focus();
        } catch (error) {
            ui.crop.error.textContent = error.message || "Gagal menyimpan foto. Silakan coba lagi.";
            await showAccountAlert("error", "Foto belum tersimpan", ui.crop.error.textContent);
            setPhotoNotice(ui.crop.error.textContent, "error");
        } finally {
            photoBusy = false;
            ui.crop.apply.disabled = false;
            ui.crop.close.disabled = false;
            ui.crop.zoom.disabled = false;
            ui.crop.apply.textContent = "Siapkan Foto";
            setBusy();
        }
    }

    async function saveProfilePhoto() {
        if (!photoDraft || loading || saving || sipSaving || photoBusy) return;
        photoBusy = true;
        setBusy();
        setPhotoNotice("Menyimpan foto...");
        try {
            const formData = new FormData();
            formData.append("photo", photoDraft, "profile.jpg");
            const result = await request("attendance/upload_profile_photo", formData);
            if (!result.photo_url) throw new Error("Server belum mengonfirmasi foto profil.");
            const message = result.message || "Foto profil berhasil disimpan.";
            clearPhotoDraft();
            setProfilePhoto(result.photo_url, Boolean(result.user_photo));
            await showAccountAlert("success", "Berhasil", message);
            setPhotoNotice(message, "success");
        } catch (error) {
            const message = error.message || "Gagal menyimpan foto. Silakan coba lagi.";
            await showAccountAlert("error", "Foto belum tersimpan", message);
            setPhotoNotice(message, "error");
        } finally {
            photoBusy = false;
            setBusy();
        }
    }

    function clearPhotoDraft() {
        if (photoDraftUrl) URL.revokeObjectURL(photoDraftUrl);
        photoDraft = null;
        photoDraftUrl = null;
        if (!ui) return;
        ui.photoPreview.src = persistedPhotoUrl || "";
        ui.photoSave.hidden = true;
        ui.photoCancel.hidden = true;
    }

    function discardPhotoDraft() {
        if (!photoDraft || photoBusy) return;
        clearPhotoDraft();
        setPhotoNotice("");
        ui.photoUpload.focus();
    }

    function cancelPhotoCrop() {
        if (photoBusy || !ui || !cropState) return;
        cropState = null;
        ui.crop.overlay.hidden = true;
        ui.photoUpload.focus();
    }

    async function removeProfilePhoto() {
        if (loading || saving || sipSaving || photoBusy || ui.photoRemove.hidden) return;
        photoBusy = true;
        setBusy();
        setPhotoNotice("Menghapus foto profil...");
        try {
            const result = await request("attendance/delete_profile_photo", {});
            if (!result.photo_url) throw new Error("Server belum mengonfirmasi penghapusan foto.");
            if (photoDraftUrl) clearPhotoDraft();
            setProfilePhoto(result.photo_url, false);
            const message = result.message || "Foto profil dihapus.";
            await showAccountAlert("success", "Berhasil", message);
            setPhotoNotice(message, "success");
        } catch (error) {
            const message = error.message || "Gagal menghapus foto profil. Silakan coba lagi.";
            await showAccountAlert("error", "Foto belum dihapus", message);
            setPhotoNotice(message, "error");
        } finally {
            photoBusy = false;
            setBusy();
        }
    }

    function setNotice(message, kind) {
        ui.notice.textContent = message || "";
        ui.notice.dataset.kind = kind || "info";
    }

    function setPhotoNotice(message, kind) {
        ui.photoNotice.textContent = message || "";
        ui.photoNotice.dataset.kind = kind || "info";
    }

    async function showAccountAlert(icon, title, message) {
        const popup = window.Swal || (typeof Swal !== "undefined" ? Swal : null);
        if (!popup || typeof popup.fire !== "function") return;
        try {
            await popup.fire({
                icon: icon,
                title: title,
                text: String(message || ""),
                confirmButtonText: "OK",
                confirmButtonColor: "#7a3b12",
                heightAuto: false,
                returnFocus: false,
                customClass: { container: "arsita-account-swal-container", popup: "arsita-account-swal-popup" }
            });
        } catch (error) {
            // The inline result remains visible if the popup library fails.
        }
    }

    function isSipType(value) {
        return sipTypeIds.has(Number(value));
    }

    function tokenRequiresSip() {
        try {
            const encoded = String(getToken() || "").split(".")[1].replace(/-/g, "+").replace(/_/g, "/");
            const payload = JSON.parse(atob(encoded.padEnd(Math.ceil(encoded.length / 4) * 4, "=")));
            return isSipType(payload.tipe_pegawai_id);
        } catch (error) {
            return false;
        }
    }

    function updateSipProfile(profile, preserveDraft) {
        const draft = ui.controls.nomor_sip.value;
        const previousExpected = sipExpected;
        const keepDraft = preserveDraft && sipSourceSimrs && draft !== sipBaseline;
        // Eligibility follows the saved profile, never an unsaved dropdown value.
        requiresSip = typeof profile.requires_sip === "boolean" ? profile.requires_sip : tokenRequiresSip();
        sipAvailable = profile.sip_available === true;
        ui.nikNotice.hidden = false;
        sipSourceSimrs = Number(profile.tipe_pegawai_id) === 1;
        sipSimrsAvailable = sipSourceSimrs && profile.sip_source === "simrs" && profile.sip_simrs_available === true
            && (profile.sip_expected === null || typeof profile.sip_expected === "string")
            && (profile.nomor_sip === null || typeof profile.nomor_sip === "string");
        sipExpected = sipSimrsAvailable ? profile.sip_expected : null;
        sipBaseline = profile.nomor_sip === null || profile.nomor_sip === undefined ? "" : String(profile.nomor_sip);
        ui.sipSection.hidden = !requiresSip;
        ui.sipSave.hidden = !sipSourceSimrs;
        ui.controls.nomor_sip.maxLength = sipSourceSimrs ? 60 : 100;
        ui.sipDescription.textContent = sipSourceSimrs
            ? "Nomor SIP terhubung ke SIMRS. Gunakan Simpan Nomor SIP untuk memperbaruinya. Tanggal kedaluwarsa disimpan melalui Simpan Perubahan."
            : "Surat Izin Praktik";
        if (requiresSip) {
            if ((sipSourceSimrs && sipSimrsAvailable) || (!sipSourceSimrs && sipAvailable)) {
                ui.controls.nomor_sip.value = sipBaseline;
                ui.controls.nomor_sip.setCustomValidity("");
            } else ui.controls.nomor_sip.value = "";
            if (sipAvailable && Object.prototype.hasOwnProperty.call(profile, "sip_berlaku_sampai")) {
                ui.controls.sip_berlaku_sampai.value = profile.sip_berlaku_sampai || "";
                ui.controls.sip_berlaku_sampai.setCustomValidity("");
            }
        }
        if (keepDraft && sipSourceSimrs) {
            ui.controls.nomor_sip.value = draft;
            if (previousExpected !== sipExpected) sipReloadRequired = true;
        }
        const unavailable = sipSourceSimrs ? !sipSimrsAvailable : !sipAvailable;
        const mirrorPending = sipSourceSimrs && sipSimrsAvailable && profile.sip_mirror_synced === false;
        ui.sipNotice.hidden = !unavailable && !sipReloadRequired && !mirrorPending;
        ui.sipNotice.textContent = sipReloadRequired
            ? "Muat ulang profil untuk memeriksa nomor SIP terbaru sebelum menyimpan lagi. Simpan perubahan profil lain terlebih dahulu jika diperlukan."
            : mirrorPending ? "Nomor SIP terbaru dari SIMRS sudah ditampilkan. Salinan data di ARSITA belum diperbarui. Hubungi Admin SDM bila tetap berbeda."
            : sipSourceSimrs ? (profile.sip_simrs_message || "Nomor SIP belum dapat diambil dari SIMRS. Profil lain tetap dapat diperbarui.")
                : "Data SIP belum tersedia. Hubungi admin.";
        ui.sipReload.hidden = !sipSourceSimrs || (!unavailable && !sipReloadRequired);
    }

    function canSubmitSip() {
        return requiresSip && sipAvailable && isSipType(ui.controls.tipe_pegawai_id.value);
    }

    function canSaveSimrsSip() {
        return requiresSip && sipSourceSimrs && sipSimrsAvailable && !sipReloadRequired && ui.retry.hidden;
    }

    async function saveSimrsSip() {
        if (loading || saving || sipSaving || photoBusy || !canSaveSimrsSip()) return;
        const value = ui.controls.nomor_sip.value.trim();
        const valid = Array.from(value).length <= 60 && !/[\u0000-\u001f\u007f-\u009f]/.test(value);
        ui.controls.nomor_sip.setCustomValidity(valid ? "" : "Nomor SIP maksimal 60 karakter dan tidak boleh berisi karakter kontrol.");
        if (!ui.controls.nomor_sip.reportValidity()) return;
        sipSaving = true;
        ui.sipNotice.hidden = false;
        ui.sipNotice.textContent = "Menyimpan nomor SIP...";
        setBusy();
        try {
            const result = await request("attendance/update_simrs_sip", { nomor_sip: value, expected_sip: sipExpected });
            const data = result.data;
            if (!data || (data.nomor_sip !== null && typeof data.nomor_sip !== "string")
                || (data.sip_expected !== null && typeof data.sip_expected !== "string")
                || typeof data.sip_mirror_synced !== "boolean") {
                throw new Error("Server belum mengonfirmasi perubahan nomor SIP.");
            }
            sipExpected = data.sip_expected;
            sipBaseline = data.nomor_sip === null ? "" : data.nomor_sip;
            ui.controls.nomor_sip.value = sipBaseline;
            ui.sipNotice.textContent = result.warning || (data.sip_mirror_synced === false
                ? "Nomor SIP sudah tersimpan di SIMRS. Salinan data di ARSITA belum diperbarui. Hubungi Admin SDM bila tetap berbeda."
                : result.message || "Nomor SIP berhasil disimpan.");
            await showAccountAlert(data.sip_mirror_synced ? "success" : "warning", "Nomor SIP tersimpan", ui.sipNotice.textContent);
        } catch (error) {
            sipReloadRequired = true;
            ui.sipReload.hidden = false;
            ui.sipNotice.textContent = (error.message || "Nomor SIP belum dapat disimpan.")
                + " Muat ulang profil untuk memeriksa data terbaru sebelum mencoba lagi. Simpan perubahan profil lain terlebih dahulu jika diperlukan.";
            await showAccountAlert("error", "Nomor SIP belum dikonfirmasi", ui.sipNotice.textContent);
        } finally {
            sipSaving = false;
            setBusy();
        }
    }

    function setBusy() {
        const busy = loading || saving || sipSaving || photoBusy;
        Object.keys(ui.controls).forEach(function (name) { ui.controls[name].disabled = busy; });
        sipFields.forEach(function (field) { ui.controls[field.name].disabled = busy || !canSubmitSip(); });
        if (sipSourceSimrs) ui.controls.nomor_sip.disabled = busy || !canSaveSimrsSip();
        ui.sipSave.disabled = busy || !canSaveSimrsSip();
        ui.sipSave.textContent = sipSaving ? "Menyimpan Nomor SIP..." : "Simpan Nomor SIP";
        ui.sipReload.disabled = busy;
        ui.retry.disabled = busy;
        ui.save.disabled = busy || ui.retry.hidden === false;
        ui.save.textContent = saving ? "Menyimpan..." : "Simpan Data";
        ui.photoUpload.disabled = busy;
        ui.photoSave.disabled = busy || ui.photoSave.hidden;
        ui.photoCancel.disabled = busy || ui.photoCancel.hidden;
        ui.photoRemove.disabled = busy;
        ui.back.disabled = saving || sipSaving || photoBusy;
        ui.edit.close.disabled = saving || sipSaving || photoBusy;
        ui.form.setAttribute("aria-busy", String(busy));
    }

    function showMenu() {
        if (saving || sipSaving || photoBusy) return;
        loadGeneration++;
        loading = false;
        resetFromAccount = false;
        ui.menu.overlay.hidden = false;
        ui.edit.overlay.hidden = true;
        ui.name.textContent = localStorage.getItem("user_name") || "Akun Pegawai";
        activeView = "menu";
        document.body.classList.add("arsita-account-open");
        ui.editButton.focus();
    }

    function openAccount() {
        createUi();
        if (!activeView) returnFocus = document.activeElement;
        showMenu();
    }

    function closeAccount() {
        if (saving || sipSaving || photoBusy || !ui) return;
        loadGeneration++;
        loading = false;
        ui.menu.overlay.hidden = true;
        ui.edit.overlay.hidden = true;
        activeView = null;
        resetFromAccount = false;
        document.body.classList.remove("arsita-account-open");
        if (returnFocus && returnFocus.isConnected) returnFocus.focus();
    }

    function openEdit() {
        ui.menu.overlay.hidden = true;
        ui.edit.overlay.hidden = false;
        activeView = "edit";
        ui.content.scrollTop = 0;
        ui.edit.panel.focus();
        loadProfile();
    }

    async function request(path, body) {
        const token = getToken();
        if (!token) throw new Error("Sesi Anda berakhir. Silakan login kembali.");
        const controller = typeof AbortController === "function" ? new AbortController() : null;
        let timeout;
        const deadline = new Promise(function (resolve, reject) {
            timeout = setTimeout(function () {
                if (controller) controller.abort();
                reject(new Error("Server belum merespons. Silakan muat ulang untuk memeriksa data terbaru."));
            }, 15000);
        });
        try {
            const response = await Promise.race([fetch(ACCOUNT_API_BASE + path, {
                method: body === undefined ? "GET" : "POST",
                headers: Object.assign(
                    { Accept: "application/json", Authorization: "Bearer " + token },
                    body === undefined || body instanceof FormData ? {} : { "Content-Type": "application/json" }
                ),
                cache: "no-store",
                body: body === undefined ? undefined : body instanceof FormData ? body : JSON.stringify(body),
                signal: controller ? controller.signal : undefined
            }), deadline]);
            let result;
            const responseText = await Promise.race([
                typeof response.text === "function" ? response.text() : response.json().then(JSON.stringify),
                deadline
            ]);
            try { result = JSON.parse(responseText); }
            catch (error) {
                if (response.status === 404) {
                    throw new Error("Endpoint tidak ditemukan di server (HTTP 404).");
                }
                if (response.status >= 500) {
                    throw new Error("Server mengalami error (HTTP " + response.status + "). Periksa log aplikasi.");
                }
                throw new Error("Server mengirim respons yang tidak valid (HTTP " + response.status + ").");
            }
            if (!response.ok || !result || !result.status) {
                const failure = new Error(response.status === 401 ? "Sesi Anda berakhir. Silakan login kembali."
                    : result && result.message ? String(result.message) : "Permintaan gagal. Silakan coba lagi.");
                failure.code = result && result.code;
                throw failure;
            }
            return result;
        } catch (error) {
            if (error.name === "AbortError") throw new Error("Server belum merespons. Silakan coba lagi.");
            if (error instanceof TypeError) throw new Error("Tidak dapat terhubung ke server. Periksa koneksi Anda.");
            throw error;
        } finally {
            if (timeout) clearTimeout(timeout);
        }
    }

    async function loadProfile() {
        if (loading || saving || sipSaving || photoBusy) return;
        const generation = ++loadGeneration;
        loading = true;
        ui.retry.hidden = true;
        ui.form.reset();
        updateSipProfile({ requires_sip: false, sip_available: false });
        setNotice("Memuat profil Anda...");
        setBusy();
        try {
            const result = await request("attendance/me");
            if (generation !== loadGeneration || activeView !== "edit") return;
            if (!result.data || typeof result.data !== "object") throw new Error("Data profil belum tersedia. Silakan muat ulang.");
            setProfilePhoto(result.data.photo_url, Boolean(result.data.user_photo));
            fields.forEach(function (field) {
                const control = ui.controls[field.name];
                const value = result.data[field.name];
                if (field.options || field.optionSource) populateOptions(control, field, result.options || {}, value);
                control.value = value === null || value === undefined ? "" : String(value);
                if (control.tagName === "SELECT" && value !== null && value !== undefined && String(value) !== "" && control.value !== String(value)) {
                    const currentLabel = field.name === "divisiid" ? result.data.divisi : field.name === "tipe_pegawai_id" ? result.data.ket_tipe_pegawai : value;
                    const currentOption = node("option", "", String(currentLabel || value));
                    currentOption.value = String(value);
                    control.append(currentOption);
                    control.value = String(value);
                }
                if (control.tagName === "SELECT" && window.jQuery && window.jQuery.fn.select2) {
                    window.jQuery(control).trigger("change.select2");
                }
                control.setCustomValidity("");
            });
            sipReloadRequired = false;
            updateSipProfile(result.data);
            setNotice("");
        } catch (error) {
            if (generation !== loadGeneration || activeView !== "edit") return;
            setNotice(error.message || "Gagal memuat profil Anda.", "error");
            ui.retry.hidden = false;
        } finally {
            if (generation === loadGeneration && activeView === "edit") {
                loading = false;
                setBusy();
            }
        }
    }

    async function saveProfile(event) {
        event.preventDefault();
        if (loading || saving || sipSaving || photoBusy || !ui.retry.hidden) return;
        setBusy();
        ui.controls.nama.setCustomValidity(ui.controls.nama.value.trim() ? "" : "Nama dengan gelar wajib diisi.");
        ui.controls.telpon.setCustomValidity(/^[-+().\d\s]*$/.test(ui.controls.telpon.value.trim()) ? "" : "Telepon hanya boleh berisi angka, spasi, +, -, titik, dan tanda kurung.");
        const nik = ui.controls.nik.value.trim();
        ui.controls.nik.setCustomValidity(nik === "" || (/^[0-9]{16}$/.test(nik) && !/^0+$/.test(nik))
            ? "" : "NIK harus berisi tepat 16 angka dan tidak boleh seluruhnya nol, atau dikosongkan.");
        // Doctor SIP has its own save action and must not block other profile fields.
        if (sipSourceSimrs) ui.controls.nomor_sip.disabled = true;
        const valid = ui.form.reportValidity();
        setBusy();
        if (!valid) return;
        const body = {};
        fields.forEach(function (field) { body[field.name] = ui.controls[field.name].value.trim(); });
        if (canSubmitSip()) {
            sipFields.forEach(function (field) {
                if (field.name !== "nomor_sip" || !sipSourceSimrs) body[field.name] = ui.controls[field.name].value.trim();
            });
        }
        saving = true;
        setNotice("Menyimpan perubahan...");
        setBusy();
        try {
            const result = await request("attendance/update_profile", body);
            if (!result.data || !result.token) throw new Error("Server belum mengonfirmasi perubahan akun. Silakan muat ulang profil Anda.");
            saveToken(result.token);
            const savedName = String(result.data.nama || body.nama);
            localStorage.setItem("user_name", savedName);
            setProfilePhoto(result.data.photo_url, Boolean(result.data.user_photo));
            const header = document.getElementById("headerUser");
            if (header) header.textContent = savedName;
            ui.name.textContent = savedName;
            fields.forEach(function (field) {
                if (Object.prototype.hasOwnProperty.call(result.data, field.name)) {
                    const value = result.data[field.name];
                    ui.controls[field.name].value = value === null || value === undefined ? "" : String(value);
                    if (ui.controls[field.name].tagName === "SELECT" && window.jQuery && window.jQuery.fn.select2) {
                        window.jQuery(ui.controls[field.name]).trigger("change.select2");
                    }
                }
            });
            updateSipProfile(result.data, true);
            const message = result.message || "Profil berhasil diperbarui.";
            await showAccountAlert("success", "Berhasil", message);
            setNotice(message, "success");
        } catch (error) {
            const message = error.message || "Gagal menyimpan profil. Silakan coba lagi.";
            await showAccountAlert("error", "Profil belum tersimpan", message);
            setNotice(message, "error");
        } finally {
            saving = false;
            setBusy();
        }
    }

    function openReset() {
        const reset = document.getElementById("popupResetPIN");
        if (!reset) return;
        ui.menu.overlay.hidden = true;
        ui.edit.overlay.hidden = true;
        resetFromAccount = true;
        activeView = "reset";
        reset.style.display = "flex";
        const pin = document.getElementById("newPIN");
        if (pin) pin.focus();
    }

    function returnFromReset() {
        if (!resetFromAccount) return;
        const reset = document.getElementById("popupResetPIN");
        if (reset) reset.style.display = "none";
        showMenu();
    }

    function handleKeyboard(event) {
        if (!activeView) return;
        // SweetAlert handles its own focus while the existing PIN flow is open.
        if (document.querySelector(".swal2-container")) return;
        if (ui && !ui.crop.overlay.hidden) {
            if (event.key === "Escape") {
                event.preventDefault();
                cancelPhotoCrop();
            } else if (event.key === "Tab") {
                const focusable = [ui.crop.close, ui.crop.zoom, ui.crop.apply]
                    .filter(function (element) { return !element.disabled; });
                const first = focusable[0];
                const last = focusable[focusable.length - 1];
                if (event.shiftKey && document.activeElement === first) {
                    event.preventDefault();
                    last.focus();
                } else if (!event.shiftKey && document.activeElement === last) {
                    event.preventDefault();
                    first.focus();
                }
            }
            return;
        }
        if (document.querySelector(".select2-container--open")) return;
        if (event.key === "Escape") {
            event.preventDefault();
            if (activeView === "reset") returnFromReset();
            else if (activeView === "edit") showMenu();
            else closeAccount();
            return;
        }
        if (event.key !== "Tab") return;
        const container = activeView === "reset" ? document.getElementById("popupResetPIN") : ui[activeView].panel;
        const focusable = Array.from(container.querySelectorAll("button:not(:disabled), input:not(:disabled), select:not(:disabled), [tabindex='0']")).filter(function (element) {
            return !element.hidden && element.getClientRects().length > 0;
        });
        if (!focusable.length) {
            event.preventDefault();
            container.focus();
            return;
        }
        const first = focusable[0];
        const last = focusable[focusable.length - 1];
        if (event.shiftKey && (document.activeElement === first || document.activeElement === container || !container.contains(document.activeElement))) {
            event.preventDefault();
            last.focus();
        } else if (!event.shiftKey && (document.activeElement === last || !container.contains(document.activeElement))) {
            event.preventDefault();
            first.focus();
        }
    }

    async function showProfileCompletionNotice() {
        let fields;
        try {
            const stored = sessionStorage.getItem("profile_completion_notice");
            sessionStorage.removeItem("profile_completion_notice");
            fields = JSON.parse(stored || "[]");
        } catch (error) {
            return;
        }
        const labels = { tipe_pegawai_id: "tipe pegawai", jeniskelamin: "jenis kelamin" };
        const missing = Object.keys(labels).filter(function (field) {
            return Array.isArray(fields) && fields.includes(field);
        });
        if (!missing.length || !getToken() || typeof Swal === "undefined" || Swal.isVisible()) return;
        const focusTarget = document.getElementById("navProfile") || document.activeElement;
        const result = await Swal.fire({
            icon: "info",
            title: "Lengkapi Profil",
            text: "Data " + missing.map(function (field) { return labels[field]; }).join(" dan ") + " belum lengkap. Silakan lengkapi profil Anda.",
            showCancelButton: true,
            confirmButtonText: "Lengkapi Profil",
            cancelButtonText: "Nanti",
            reverseButtons: true,
            buttonsStyling: false,
            customClass: {
                container: "arsita-profile-reminder-swal-container",
                popup: "arsita-menu-swal",
                confirmButton: "arsita-swal-confirm",
                cancelButton: "arsita-swal-cancel"
            }
        });
        if (!result.isConfirmed) return;
        openAccount();
        returnFocus = focusTarget;
        openEdit();
    }

    const savedPhotoUrl = localStorage.getItem("profile_photo_url");
    if (savedPhotoUrl) setHeaderPhoto(savedPhotoUrl);
    if (localStorage.getItem("jwt")) {
        request("attendance/profile_photo").then(function (result) {
            if (!result.photo_url) throw new Error("Server belum mengirim foto profil.");
            setProfilePhoto(result.photo_url, Boolean(result.user_photo));
        }).catch(function (error) {
            console.error("Gagal memuat foto profil:", error);
        });
    }
    window.openArsitaAccountSettings = openAccount;
    showProfileCompletionNotice().catch(function () {
        console.error("Pengingat profil belum dapat ditampilkan.");
    });
})();
