(() => {
  const applyTheme = () => {
    if (document.body) document.body.dataset.theme = "light";
    document.documentElement.dataset.theme = "light";
    try { localStorage.removeItem("secondspace:theme"); } catch (_) {}
  };

  applyTheme();


  const initializePreferences = () => {
    applyTheme();
    document.querySelectorAll("#theme-toggle, .theme-toggle").forEach(button => button.remove());
    const headerActions = document.querySelector(".header-actions");
    if (!headerActions) {
      let savedLanguage = "id";
      try { savedLanguage = localStorage.getItem("secondspace:language") || "id"; } catch (_) {}
      const language = savedLanguage === "en" ? "en" : "id";
      document.documentElement.lang = language;
      applyPageLanguage(language);
      return;
    }

    let preference = headerActions.querySelector(".preference-controls");
    if (!preference) {
      preference = document.createElement("div");
      preference.className = "preference-controls";
      preference.setAttribute("aria-label", "Pengaturan tampilan");
      headerActions.insertBefore(preference, headerActions.firstChild);
    }

    if (!preference.querySelector("#language-select")) {
      const language = document.createElement("label");
      language.className = "language-control";
      language.htmlFor = "language-select";
      language.title = "Pilih bahasa";
      language.innerHTML = '<svg class="icon language-globe" aria-hidden="true" viewBox="0 0 24 24"><circle cx="12" cy="12" r="9"/><path d="M3 12h18M12 3a15 15 0 0 1 0 18M12 3a15 15 0 0 0 0 18"/></svg><select id="language-select" aria-label="Pilih bahasa"><option value="id">ID</option><option value="en">EN</option></select>';
      preference.appendChild(language);
    } else {
      const existingLanguage = preference.querySelector(".language-control");
      if (existingLanguage && !existingLanguage.querySelector(".language-globe")) {
        existingLanguage.insertAdjacentHTML("afterbegin", '<svg class="icon language-globe" aria-hidden="true" viewBox="0 0 24 24"><circle cx="12" cy="12" r="9"/><path d="M3 12h18M12 3a15 15 0 0 1 0 18M12 3a15 15 0 0 0 0 18"/></svg>');
        existingLanguage.querySelector(".language-label")?.remove();
      }
    }

    const languageSelect = preference.querySelector("#language-select");
    let selectedLanguage = "id";
    try { selectedLanguage = localStorage.getItem("secondspace:language") || "id"; } catch (_) {}
    languageSelect.value = selectedLanguage === "en" ? "en" : "id";
    languageSelect.onchange = () => {
      const language = languageSelect.value;
      localStorage.setItem("secondspace:language", language);
      document.documentElement.lang = language;
      applyPageLanguage(language);
    };
    applyPageLanguage(languageSelect.value);
  };

  const applyPageLanguage = language => {
    const english = language === "en";
    const notificationTranslations = {
      "Nama wajib diisi dan maksimal 120 karakter.": "Name is required and must be 120 characters or fewer.",
      "Masukkan alamat email yang valid.": "Enter a valid email address.",
      "Kampus wajib diisi dan maksimal 120 karakter.": "Campus is required and must be 120 characters or fewer.",
      "Kota atau area wajib diisi dan maksimal 100 karakter.": "City or area is required and must be 100 characters or fewer.",
      "Password harus terdiri dari 12–72 byte.": "Password must be 12–72 bytes long.",
      "Konfirmasi password belum sama.": "Password confirmation does not match.",
      "Email ini sudah digunakan akun lain.": "This email is already used by another account.",
      "Akun berhasil dibuat. Silakan masuk.": "Account created. Please sign in.",
      "Kamu berhasil keluar.": "You have signed out.",
      "Email atau password tidak valid.": "Invalid email or password.",
      "Email atau password tidak sesuai.": "Email or password is incorrect.",
      "Periksa kembali data yang kamu isi.": "Please review the information you entered.",
      "Email ini sudah terdaftar. Silakan masuk.": "This email is already registered. Please sign in.",
      "Tautan reset tidak valid atau sudah kedaluwarsa.": "This reset link is invalid or has expired.",
      "Tautan reset tidak valid atau sudah kedaluwarsa. Buat tautan baru.": "This reset link is invalid or has expired. Create a new link.",
      "Periksa kembali password yang kamu isi.": "Please review the password you entered.",
      "Password berhasil diubah. Silakan masuk dengan password baru.": "Password changed. Please sign in with your new password.",
      "Jika email terdaftar, tautan reset lokal akan tersedia di bawah. Tautan berlaku selama 20 menit.": "If the email is registered, a local reset link will appear below. The link is valid for 20 minutes."
    };
    const translateNotification = element => {
      if (!element) return;
      const currentText = element.textContent.trim();
      const indonesianText = Object.prototype.hasOwnProperty.call(notificationTranslations, currentText)
        ? currentText
        : Object.keys(notificationTranslations).find(key => notificationTranslations[key] === currentText);
      if (indonesianText) element.textContent = english ? notificationTranslations[indonesianText] : indonesianText;
      else {
        const year = currentText.match(/^Tahun masuk harus antara 1950 dan (\d+)\.$/);
        const englishYear = currentText.match(/^Enrollment year must be between 1950 and (\d+)\.$/);
        if (english && year) element.textContent = `Enrollment year must be between 1950 and ${year[1]}.`;
        else if (!english && englishYear) element.textContent = `Tahun masuk harus antara 1950 dan ${englishYear[1]}.`;
      }
    };
    document.querySelectorAll(".auth-message").forEach(translateNotification);
  };

  if (document.readyState === "loading") {
    document.addEventListener("DOMContentLoaded", initializePreferences);
  } else {
    initializePreferences();
  }
})();
