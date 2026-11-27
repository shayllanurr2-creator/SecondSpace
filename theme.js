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
      "Profil berhasil diperbarui.": "Profile updated successfully.",
      "Sesi formulir berakhir. Coba simpan profil sekali lagi.": "The form session expired. Please try saving your profile again.",
      "Sesi formulir berakhir. Muat ulang halaman lalu coba lagi.": "The form session expired. Reload the page and try again.",
      "Periksa kembali data profil yang kamu isi.": "Please review the profile information you entered.",
      "Nama wajib diisi dan maksimal 120 karakter.": "Name is required and must be 120 characters or fewer.",
      "Masukkan alamat email yang valid.": "Enter a valid email address.",
      "Kampus wajib diisi dan maksimal 120 karakter.": "Campus is required and must be 120 characters or fewer.",
      "Kota atau area wajib diisi dan maksimal 100 karakter.": "City or area is required and must be 100 characters or fewer.",
      "Password harus terdiri dari 12–72 byte.": "Password must be 12–72 bytes long.",
      "Konfirmasi password belum sama.": "Password confirmation does not match.",
      "Foto profil tidak berhasil diunggah.": "Profile photo upload failed.",
      "Foto profil tidak valid.": "Invalid profile photo.",
      "Foto profil maksimal 2 MB.": "Profile photo must be no larger than 2 MB.",
      "Foto profil harus JPEG, PNG, atau WebP.": "Profile photo must be JPEG, PNG, or WebP.",
      "Foto profil tidak dapat dibaca.": "Profile photo could not be read.",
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
    const navLinks = document.querySelectorAll(".main-nav .nav-link");
    const labels = english ? ["Explore", "Saved", "Messages", "My profile"] : ["Jelajahi", "Disimpan", "Pesan", "Profil saya"];
    navLinks.forEach((link, index) => {
      const count = link.querySelector(".saved-count");
      const textNodes = [...link.childNodes].filter(node => node.nodeType === Node.TEXT_NODE);
      if (textNodes.length) textNodes[0].textContent = labels[index] + " ";
      else link.insertAdjacentText("afterbegin", labels[index] + " ");
      if (count) link.appendChild(count);
    });
    const sellButton = document.querySelector(".header-actions .sell-button span");
    if (sellButton) sellButton.textContent = english ? "Sell item" : "Jual barang";

    const idPageMappings = [
      [".messages-title h1", "Messages", "Pesan"],
      [".messages-title p", "Conversations with buyers and sellers.", "Percakapanmu dengan pembeli dan penjual."],
      [".messages-title .eyebrow", "CHAT ROOM", "RUANG OBROLAN"],
      [".inbox-heading h2", "All messages", "Semua pesan"],
      [".thread-empty h2", "Choose a conversation", "Pilih percakapan"],
      [".thread-empty p", "Choose a message on the left to view the conversation.", "Pilih pesan di sebelah kiri untuk melihat obrolan."],
      [".messages-inbox-list .chat-empty", "Loading conversations…", "Memuat percakapan…"],
      [".profile-page-title h1", "My profile", "Profil saya"],
      [".profile-page-title .eyebrow", "YOUR ACCOUNT AND ACTIVITY", "AKUN DAN AKTIVITASMU"],
      [".profile-page-title > p", "Manage your account information and view your marketplace activity.", "Kelola informasi akun dan lihat aktivitas marketplace-mu."],
      [".profile-page-edit", "Edit profile", "Edit profil"],
      [".profile-editor-header .eyebrow", "YOUR ACCOUNT, YOUR WAY", "AKUNMU, CARA KAMU"],
      [".profile-editor-header h1", "Edit profile", "Edit profil"],
      [".profile-editor-header p", "Update your personal details and campus information.", "Perbarui data diri dan informasi kampusmu."],
      [".profile-edit-form .profile-photo-field label > span", "Profile photo", "Foto profil"],
      [".profile-edit-form .profile-photo-field small", "JPEG, PNG, or WebP up to 2 MB", "JPEG, PNG, atau WebP maksimal 2 MB"],
      [".profile-edit-form label:has([name='name']) > span", "Full name", "Nama lengkap"],
      [".profile-edit-form label:has([name='email']) > span", "Email", "Email"],
      [".profile-edit-form label:has([name='campus']) > span", "Campus / university", "Kampus / universitas"],
      [".profile-edit-form label:has([name='city']) > span", "City / area", "Kota / area"],
      [".profile-edit-form label:has([name='enrollment_year']) > span", "Enrollment year", "Tahun masuk"],
      [".profile-page-save", "Save changes", "Simpan perubahan"],
      [".profile-page-stats > div:nth-child(1) span", "Active items", "Barang aktif"],
      [".profile-page-stats > div:nth-child(2) span", "Transaction history", "Riwayat transaksi"],
      [".profile-page-stats > div:nth-child(3) span", "Total items posted", "Total barang dipasang"],
      [".profile-logout-button", "Log out", "Keluar dari akun"],
      [".profile-page-message.success", "Profile updated successfully.", "Profil berhasil diperbarui."]
    ];
    idPageMappings.forEach(([selector, en, id]) => {
      const element = document.querySelector(selector);
      if (element) element.textContent = english ? en : id;
    });
    document.querySelectorAll(".profile-page-message, .auth-message").forEach(translateNotification);

    const profileSummary = document.querySelector(".profile-summary");
    if (profileSummary) profileSummary.setAttribute("aria-label", english ? "Profile summary" : "Ringkasan profil");
    const profileTabsNav = document.querySelector(".profile-page-tabs");
    if (profileTabsNav) profileTabsNav.setAttribute("aria-label", english ? "Profile activity" : "Aktivitas profil");
    const accountActions = document.querySelector(".profile-account-actions");
    if (accountActions) accountActions.setAttribute("aria-label", english ? "Account" : "Akun");

    const profileTabs = document.querySelectorAll(".profile-page-tabs a");
    const profileTabLabels = profileTabs.length === 2
      ? (english ? ["Posted items", "Reviews"] : ["Barang dipasang", "Ulasan"])
      : (english ? ["My items", "Transaction history", "Reviews"] : ["Barang saya", "Riwayat transaksi", "Ulasan"]);
    profileTabs.forEach((tab, index) => {
      if (profileTabLabels[index]) tab.textContent = profileTabLabels[index];
    });

    document.querySelectorAll(".profile-summary-copy > p").forEach(element => {
      if (english) {
        element.textContent = element.textContent
          .replace(/^Mahasiswa /, "Student ")
          .replace(" · angkatan ", " · class of ")
          .replace("Lengkapi informasi kampusmu.", "Complete your campus information.");
      } else {
        element.textContent = element.textContent
          .replace(/^Student /, "Mahasiswa ")
          .replace(" · class of ", " · angkatan ")
          .replace("Complete your campus information.", "Lengkapi informasi kampusmu.");
      }
    });

    document.querySelectorAll(".profile-page-status").forEach(element => {
      if (element.classList.contains("pending")) {
        element.textContent = english ? "Pending approval" : "Menunggu persetujuan";
      } else if (element.classList.contains("rejected")) {
        element.textContent = english ? "Rejected" : "Ditolak";
      } else if (element.classList.contains("sold")) {
        element.textContent = english ? "Item sold" : "Barang terjual";
      } else if (element.classList.contains("approved")) {
        element.textContent = english ? "Approved" : "Disetujui";
      } else {
        const rating = element.textContent.trim().match(/^(\d+)\/5$/);
        element.textContent = rating ? `${rating[1]}/5` : (english ? "Active" : "Aktif");
      }
    });

    document.querySelectorAll(".transaction-item small").forEach(element => {
      element.textContent = english
        ? element.textContent.replace(/^Pembelian · /, "Purchase · ").replace(/^Barang terjual · /, "Item sold · ")
        : element.textContent.replace(/^Purchase · /, "Pembelian · ").replace(/^Item sold · /, "Barang terjual · ");
    });

    document.querySelectorAll(".profile-page-empty h2").forEach(element => {
      const translations = {
        "Belum ada barang": "No items yet",
        "Belum ada riwayat transaksi": "No transaction history yet",
        "Belum ada ulasan": "No reviews yet"
      };
      const reverse = Object.fromEntries(Object.entries(translations).map(([id, en]) => [en, id]));
      element.textContent = english ? (translations[element.textContent] || element.textContent) : (reverse[element.textContent] || element.textContent);
    });
    document.querySelectorAll(".profile-page-empty p").forEach(element => {
      const translations = {
        "Barang yang kamu pasang akan muncul di sini.": "Items you post will appear here.",
        "Penjual ini belum memasang barang lain.": "This seller has not posted any other items.",
        "Transaksi yang tercatat di akunmu akan muncul di sini.": "Transactions recorded on your account will appear here.",
        "Ulasan akan muncul di sini jika tersedia.": "Reviews will appear here when available."
      };
      const reverse = Object.fromEntries(Object.entries(translations).map(([id, en]) => [en, id]));
      element.textContent = english ? (translations[element.textContent] || element.textContent) : (reverse[element.textContent] || element.textContent);
    });
    document.querySelectorAll(".profile-page-empty a").forEach(element => {
      element.textContent = english ? "Browse and post items" : "Jelajahi dan pasang barang";
    });
    document.querySelectorAll(".profile-page-item small").forEach(element => {
      if (english) {
        element.textContent = element.textContent
          .replace(" · Aktif", " · Active")
          .replace(" · Terjual", " · Sold");
      } else {
        element.textContent = element.textContent
          .replace(" · Active", " · Aktif")
          .replace(" · Sold", " · Terjual");
      }
    });
    const moderationNotice = document.querySelector(".profile-moderation-notice");
    if (moderationNotice) moderationNotice.textContent = english
      ? "Some items were rejected. See the rejection reason in your item list."
      : "Ada barang yang ditolak. Lihat alasan penolakan pada daftar barangmu.";
    document.querySelectorAll(".rejection-reason-label").forEach(element => {
      element.textContent = english ? "Rejection reason:" : "Alasan penolakan:";
    });
    const listingPrivacy = document.querySelector(".profile-listings-privacy");
    if (listingPrivacy) listingPrivacy.textContent = english
      ? "Only you can see your items and their approval status."
      : "Daftar dan status barang ini hanya bisa dilihat olehmu.";
    document.querySelectorAll(".profile-seller-rating-legend").forEach(element => {
      element.textContent = english ? "Rate the seller" : "Beri rating untuk penjual";
    });
    document.querySelectorAll(".profile-rating-caption").forEach(element => {
      element.textContent = element.dataset.count + (english ? " seller reviews" : " ulasan penjual");
    });
    document.querySelectorAll(".profile-rating-cta").forEach(element => {
      element.textContent = english ? "Add a review" : "Tambahkan ulasan";
    });
    document.querySelectorAll(".profile-public-review h2").forEach(element => {
      element.textContent = english ? "Seller review" : "Ulasan penjual";
    });
    document.querySelectorAll(".profile-review-product").forEach(element => {
      element.textContent = (english ? "Transaction: " : "Transaksi: ") + element.dataset.product;
    });
    document.querySelectorAll(".profile-review-status").forEach(element => {
      element.textContent = english ? element.dataset.english : element.dataset.indonesian;
    });
    document.querySelectorAll(".profile-seller-rating-form button").forEach(element => {
      element.textContent = english ? "Submit rating" : "Kirim rating";
    });
    document.querySelectorAll(".profile-seller-rating-form .sr-only").forEach(element => {
      element.textContent = element.textContent.replace(" bintang", " stars");
      if (!english) element.textContent = element.textContent.replace(" stars", " bintang");
    });
    document.querySelectorAll(".profile-seller-rating-submitted").forEach(element => {
      const rating = Number(element.dataset.rating);
      element.textContent = `${english ? "Your rating:" : "Rating kamu:"} ${"★".repeat(rating)}${"☆".repeat(5 - rating)}`;
    });
    document.dispatchEvent(new CustomEvent("secondspace:languagechange", { detail: { language } }));
    document.querySelector(".inbox-panel")?.setAttribute("aria-label", english ? "Conversation list" : "Daftar percakapan");
    document.querySelector(".thread-panel")?.setAttribute("aria-label", english ? "Conversation" : "Percakapan");
  };

  if (document.readyState === "loading") {
    document.addEventListener("DOMContentLoaded", initializePreferences);
  } else {
    initializePreferences();
  }
})();
