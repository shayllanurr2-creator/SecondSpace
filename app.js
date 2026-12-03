const provinces = [
  "Aceh", "Bali", "Banten", "Bengkulu", "DI Yogyakarta", "DKI Jakarta",
  "Gorontalo", "Jambi", "Jawa Barat", "Jawa Tengah", "Jawa Timur",
  "Kalimantan Barat", "Kalimantan Selatan", "Kalimantan Tengah", "Kalimantan Timur",
  "Kalimantan Utara", "Kepulauan Bangka Belitung", "Kepulauan Riau", "Lampung",
  "Maluku", "Maluku Utara", "Nusa Tenggara Barat", "Nusa Tenggara Timur",
  "Papua", "Papua Barat", "Papua Barat Daya", "Papua Pegunungan",
  "Papua Selatan", "Papua Tengah", "Riau", "Sulawesi Barat", "Sulawesi Selatan",
  "Sulawesi Tengah", "Sulawesi Tenggara", "Sulawesi Utara", "Sumatera Barat",
  "Sumatera Selatan", "Sumatera Utara"
];
const products = [];
const currentUser = JSON.parse(document.body.dataset.userProfile);
const savedStorageKey = `secondspace:saved:${currentUser.id}`;
let initialSavedIds = [];
try {
  const storedSavedIds = JSON.parse(localStorage.getItem(savedStorageKey) || "[]");
  if (Array.isArray(storedSavedIds)) initialSavedIds = storedSavedIds.map(String);
} catch (_) {
  initialSavedIds = [];
}
const initialCatalogUrl = new URL(window.location.href);
const state = {
  query: "",
  location: "all",
  priceRange: "all",
  saved: new Set(initialSavedIds),
  showSaved: initialCatalogUrl.searchParams.get("view") === "saved",
  visibleCount: 8,
  toastTimer: null,
  toastMessage: ""
};
const grid = document.querySelector("#product-grid");
const modalBackdrop = document.querySelector("#modal-backdrop");
const modalContent = document.querySelector("#modal-content");
const locationFilter = document.querySelector("#location-filter");
const priceFilter = document.querySelector("#price-filter");
const filterToggle = document.querySelector("#filter-toggle");
const filterPanel = document.querySelector("#catalog-filter-panel");

const languageSelect = document.querySelector("#language-select");
let currentLanguage = "id";
const notificationTranslations = {
  "Listing tidak dapat dimuat.": "Items could not be loaded.",
  "Chat tidak dapat dibuka.": "Chat could not be opened.",
  "Chat tidak dapat dimuat.": "Chat could not be loaded.",
  "Tulis pesan atau pilih foto sebelum mengirim.": "Write a message or choose a photo before sending.",
  "Pesan tidak berhasil dikirim.": "Message could not be sent.",
  "Daftar chat tidak dapat dimuat.": "The chat list could not be loaded.",
  "Transaksi selesai dan chat sudah ditutup.": "Transaction complete and chat closed.",
  "Transaksi tidak dapat diselesaikan.": "Transaction could not be completed.",
  "Barang disimpan ke favorit.": "Item saved to favorites.",
  "Barang dihapus dari favorit.": "Item removed from favorites.",
  "Ukuran foto maksimal 2 MB.": "Photos can be up to 2 MB.",
  "Pilih rating dari 1 sampai 5.": "Choose a rating from 1 to 5.",
  "Rating penjual berhasil dikirim.": "Seller rating submitted.",
  "Rating tidak dapat dikirim.": "Rating could not be submitted.",
  "Barang berhasil diajukan dan sedang menunggu persetujuan admin.": "Your item was submitted and is waiting for admin approval.",
  "Barang tidak berhasil dipasang.": "Item could not be submitted.",
  "Laporan terkirim ke admin untuk ditinjau.": "Report sent to the admin for review.",
  "Laporan tidak berhasil dikirim.": "Report could not be sent.",
  "Kategori barang tidak valid.": "Invalid item category.",
  "Kondisi barang tidak valid.": "Invalid item condition.",
  "Harga barang tidak valid.": "Invalid item price.",
  "Harga harus berupa bilangan bulat minimal Rp1.000.": "Price must be a whole number of at least IDR 1,000.",
  "Barang tidak tersedia untuk chat.": "This item is not available for chat.",
  "Kamu tidak dapat memulai chat pada barangmu sendiri.": "You cannot start a chat about your own item.",
  "Chat sudah ditutup karena transaksi selesai.": "This chat is closed because the transaction is complete.",
  "Rating hanya dapat diberikan setelah transaksi selesai.": "A rating can only be submitted after the transaction is complete.",
  "Kamu sudah memberi rating untuk transaksi ini.": "You have already rated this transaction.",
  "Hanya pembeli yang dapat memberi rating kepada penjual.": "Only the buyer can rate the seller.",
  "Silakan masuk terlebih dahulu.": "Please sign in first.",
  "Sesi keamanan tidak valid. Muat ulang halaman lalu coba lagi.": "Your security session is invalid. Reload the page and try again.",
  "Server memberikan respons yang tidak dapat dibaca.": "The server returned an unreadable response.",
  "Permintaan tidak dapat diproses.": "The request could not be processed.",
  "Foto harus berupa JPEG, PNG, atau WebP dengan ukuran maksimal 2 MB.": "Photos must be JPEG, PNG, or WebP and no larger than 2 MB.",
  "Isi file foto tidak valid.": "The photo file is invalid.",
  "ID percakapan tidak valid.": "Invalid conversation ID.",
  "Percakapan tidak ditemukan.": "Conversation not found.",
  "Percakapan tidak valid.": "Invalid conversation.",
  "Transaksi ini sudah selesai dan chat telah ditutup.": "This transaction is already complete and the chat is closed.",
  "Transaksi ini sudah selesai.": "This transaction is already complete.",
  "Pesan harus berupa teks.": "The message must be text.",
  "Pesan maksimal 2.000 karakter.": "Messages can be up to 2,000 characters.",
  "Isi pesan atau lampirkan foto.": "Write a message or attach a photo.",
  "Pilih foto di chat yang ingin dilaporkan.": "Choose a photo in the chat to report.",
  "Pilih alasan laporan yang valid.": "Choose a valid report reason.",
  "Pesan yang dilaporkan tidak valid.": "Invalid reported message.",
  "Kamu hanya dapat melaporkan pesan dari lawan bicara.": "You can only report messages from the other person.",
  "Pesan yang dipilih tidak berisi foto.": "The selected message does not contain a photo.",
  "Barang tidak valid.": "Invalid item.",
  "Pilih foto JPEG, PNG, atau WebP maksimal 2 MB.": "Choose a JPEG, PNG, or WebP photo up to 2 MB."
};
const reverseNotificationTranslations = Object.fromEntries(
  Object.entries(notificationTranslations).map(([indonesian, english]) => [english, indonesian])
);
const translations = {
  id: {
    "#explore-nav":"Jelajahi", "#saved-nav":"Disimpan", "#messages-nav":"Pesan", "#profile-nav":"Profil saya",
    "#open-sell span":"Jual barang", "#search-input":"Cari buku, lampu meja, atau apa saja...",
    "#clear-filters":"Hapus filter", "#view-all":"Lihat semua", "#load-more":"Jelajahi barang lainnya",
    "#hero-copy-title":"Barang lama, ruang baru.", ".hero-copy>p":"Temukan barang yang kamu butuhkan, atau teruskan barangmu ke mahasiswa berikutnya.",
    ".hero-link":"Mulai menjelajah", ".welcome-location span:last-child":"Marketplace mahasiswa",
    ".welcome-note":"Transaksi langsung, lebih dekat.", ".section-heading h2":"Temukan barang berikutnya.",
    "#reset-empty":"Lihat semua barang", ".empty-state h3":"Belum ketemu barangnya.",
    ".empty-state p":"Coba kata kunci atau kategori yang lain, ya."
  },
  en: {
    "#explore-nav":"Explore", "#saved-nav":"Saved", "#messages-nav":"Messages", "#profile-nav":"My profile",
    "#open-sell span":"Sell item", "#search-input":"Search books, desk lamps, or anything...",
    "#clear-filters":"Clear filters", "#view-all":"View all", "#load-more":"Explore more items",
    "#hero-copy-title":"Old items, new space.", ".hero-copy>p":"Find what you need, or pass your items to another student.",
    ".hero-link":"Start exploring", ".welcome-location span:last-child":"Student marketplace",
    ".welcome-note":"Meet in person, stay closer.", ".section-heading h2":"Find your next item.",
    "#reset-empty":"View all items", ".empty-state h3":"No item found.",
    ".empty-state p":"Try another keyword or category."
  }
};
const textTranslations = {
  "BARANGMU PUNYA CERITA BARU":"YOUR ITEM HAS A NEW STORY",
  "Pasang barang":"Post an item",
  "Semua kolom wajib diisi.":"All fields are required.",
  "Foto barang":"Item photo",
  "Pilih foto dari perangkatmu":"Choose a photo from your device",
  "Nama barang":"Item name",
  "Nama kampus":"Campus name",
  "Provinsi kampus":"Campus province",
  "Kategori":"Category",
  "Pilih kategori":"Choose category",
  "Pakaian":"Clothing",
  "Buku":"Books",
  "Elektronik":"Electronics",
  "Perlengkapan kos":"Dorm essentials",
  "Kuliah":"Campus supplies",
  "Lainnya":"Other",
  "Kondisi":"Condition",
  "Pilih kondisi":"Choose condition",
  "Like new":"Like new",
  "Sangat baik":"Excellent",
  "Bekas baik":"Good used condition",
  "Harga (Rp)":"Price (IDR)",
  "Lokasi COD":"Meet-up location",
  "Deskripsi":"Description",
  "Terbitkan barang":"Publish item",
  "SEKARANG GILIRAN BARANGMU":"NOW IT'S YOUR ITEM'S TURN",
  "Pindahan? Barangmu":"Moving out? Your items",
  "masih dicari, kok.":"are still wanted.",
  "Pasang barang gratis dan temukan mahasiswa yang membutuhkan.":"Post items for free and find students who need them.",
  "Pasang barang pertama":"Post your first item",
  "Foto barang":"Item photo",
  "yang jelas":"showing the item clearly",
  "Tentukan harga":"Set the price",
  "dan lokasi COD":"and meet-up location",
  "MUDAH, DEKAT, DAN LANGSUNG":"EASY, NEARBY, AND DIRECT",
  "Transaksi dekat.":"Nearby transactions.",
  "Hati lebih tenang.":"More peace of mind.",
  "Temukan barangnya":"Find the item",
  "Cari barang dari mahasiswa di sekitar kampusmu.":"Find items from students around your campus.",
  "Ngobrol dulu":"Chat first",
  "Tanya kondisi dan sepakati harga langsung dengan penjual.":"Ask about the condition and agree on the price directly with the seller.",
  "COD di kampus":"Meet on campus",
  "Atur waktu dan tempat bertemu yang nyaman untuk kalian.":"Choose a time and place that are convenient for both of you.",
  "Barang lama, ruang baru.":"Old items, new space.",
  "Lebih dari sekadar barang bekas":"More than secondhand items",
  "PILIHAN DI SEKITARMU":"PICKS AROUND YOU",
  "Temukan barang berikutnya.":"Find your next item.",
  "Lihat semua":"View all",
  "Cari buku, lampu meja, atau apa saja...":"Search books, desk lamps, or anything...",
  "Barang pilihan":"Item picks",
  "di sekitar kampus":"around campus",
  "Hapus filter":"Clear filters",
  "Jelajahi barang lainnya":"Explore more items",
  "Belum ketemu barangnya.":"No item found.",
  "Coba kata kunci atau kategori yang lain, ya.":"Try another keyword or category.",
  "Lihat semua barang":"View all items",
  "Profil saya":"My profile",
  "Tambahkan ulasan":"Add a review",
  "Pesan":"Messages",
  "Disimpan":"Saved",
  "Jelajahi":"Explore",
  "Jual barang":"Sell item",
  "Dibuat untuk kehidupan kampus.":"Made for campus life.",
  "Kembali ke atas":"Back to top",
  "Marketplace mahasiswa":"Student marketplace",
  "Transaksi langsung, lebih dekat.":"Direct transactions, closer to you.",
  "RUANG KEDUA UNTUK BARANGMU":"A SECOND SPACE FOR YOUR ITEMS",
  "Temukan barang yang kamu butuhkan, atau teruskan barangmu ke mahasiswa berikutnya.":"Find what you need, or pass your items to another student.",
  "Mulai menjelajah":"Start exploring",
  "1.200+ barang menemukan pemilik baru":"1,200+ items found new owners",
  "Lebih dari sekadar barang bekas":"More than secondhand items",
  "di sekitar kampus":"around campus",
  "Barang tersimpan":"Saved items",
  "Hasil pencarian":"Search results"
};

const reverseTextTranslations = Object.fromEntries(Object.entries(textTranslations).map(([id, en]) => [en, id]));
function translateDocument(language) {
  const walker = document.createTreeWalker(document.body, NodeFilter.SHOW_TEXT);
  const nodes = [];
  while (walker.nextNode()) nodes.push(walker.currentNode);
  nodes.forEach(node => {
    const value = node.textContent.trim();
    if (!value) return;
    if (language === "en" && textTranslations[value]) node.textContent = node.textContent.replace(value, textTranslations[value]);
    if (language !== "en" && reverseTextTranslations[value]) node.textContent = node.textContent.replace(value, reverseTextTranslations[value]);
  });
  document.querySelectorAll('input[placeholder], textarea[placeholder]').forEach(field => {
    if (language === "en" && textTranslations[field.placeholder]) field.placeholder = textTranslations[field.placeholder];
    if (language !== "en" && reverseTextTranslations[field.placeholder]) field.placeholder = reverseTextTranslations[field.placeholder];
  });
}

function applyLanguage(language) {
  currentLanguage = language === "en" ? "en" : "id";
  language = currentLanguage;
  document.documentElement.lang = language;
  const copy = translations[language] || translations.id;
  Object.entries(copy).forEach(([selector, text]) => {
    if (selector === "#search-input") { document.querySelector(selector)?.setAttribute("placeholder", text); return; }
    const element = document.querySelector(selector);
    if (!element) return;
    if (selector === "#hero-copy-title") {
      element.innerHTML = language === "en" ? "Old items,<br><span>new space.</span>" : "Barang lama,<br><span>ruang baru.</span>";
    } else if (selector === ".welcome-note") {
      element.childNodes.forEach(node => { if (node.nodeType === Node.TEXT_NODE && node.textContent.trim()) node.textContent = ` ${text}`; });
    } else if (selector === "#explore-nav" || selector === "#saved-nav" || selector === "#messages-nav" || selector === "#profile-nav") {
      const count = element.querySelector(".saved-count");
      element.childNodes.forEach(node => { if (node.nodeType === Node.TEXT_NODE) node.textContent = text + " "; });
      if (!count && selector === "#saved-nav") element.insertAdjacentHTML("beforeend", ' <span class="saved-count" id="saved-count" hidden>0</span>');
    } else if (selector === ".hero-link") {
      const textNode = [...element.childNodes].find(node => node.nodeType === Node.TEXT_NODE);
      if (textNode) textNode.textContent = ` ${text} `;
    } else {
      element.textContent = text;
    }
  });
  if (languageSelect) languageSelect.value = language;
  translateDocument(language);
  localStorage.setItem("secondspace:language", language);
  translateVisibleToast();
}
const savedLanguage = localStorage.getItem("secondspace:language") || "id";
document.documentElement.dataset.theme = "light";
document.body.dataset.theme = "light";
try { localStorage.removeItem("secondspace:theme"); } catch (_) {}
applyLanguage(savedLanguage);
languageSelect?.addEventListener("change", () => applyLanguage(languageSelect.value));
function setActiveCatalogNav(showSaved) {
  document.querySelector("#explore-nav").classList.toggle("active", !showSaved);
  document.querySelector("#saved-nav").classList.toggle("active", showSaved);
  document.body.classList.toggle("catalog-saved-view", showSaved);
  document.body.classList.toggle("catalog-explore-view", !showSaved);
  document.querySelector("#saved-count").hidden = !showSaved;
}
function persistSavedItems() {
  localStorage.setItem(savedStorageKey, JSON.stringify([...state.saved]));
}
function setCatalogView(showSaved) {
  state.showSaved = showSaved;
  setActiveCatalogNav(showSaved);
  const catalogUrl = new URL(window.location.href);
  if (showSaved) catalogUrl.searchParams.set("view", "saved");
  else catalogUrl.searchParams.delete("view");
  window.history.replaceState(null, "", catalogUrl);
}
setActiveCatalogNav(state.showSaved);
const money = value => `Rp${new Intl.NumberFormat("id-ID").format(value)}`;
const icon = name => `<svg class="icon"><use href="#i-${name}"/></svg>`;
const csrfToken = document.querySelector('.user-logout-form input[name="csrf_token"]').value;
async function requestApi(resource, { method = "GET", body, query = "" } = {}) {
  const headers = {};
  if (body !== undefined) headers["Content-Type"] = "application/json";
  if (method !== "GET") headers["X-CSRF-Token"] = csrfToken;
  const response = await fetch(`api.php?resource=${resource}${query}`, {
    method,
    headers,
    body: body === undefined ? undefined : JSON.stringify(body)
  });
  let result;
  try {
    result = await response.json();
  } catch {
    throw new Error("Server memberikan respons yang tidak dapat dibaca.");
  }
  if (!response.ok) throw new Error(result.error || "Permintaan tidak dapat diproses.");
  return result;
}
function imageFileToDataUrl(file) {
  return new Promise((resolve, reject) => {
    const reader = new FileReader();
    reader.addEventListener("load", () => typeof reader.result === "string"
      ? resolve(reader.result)
      : reject(new Error("Foto tidak dapat dibaca.")));
    reader.addEventListener("error", () => reject(new Error("Foto tidak dapat dibaca.")));
    reader.readAsDataURL(file);
  });
}
const provinceOptions = selectedProvince => provinces.map(province =>
  `<option value="${province}" ${province === selectedProvince ? "selected" : ""}>${province}</option>`
).join("");
const provinceSelectOptions = (selectedProvince, includeAll = false) =>
  `${includeAll ? '<option value="all">Seluruh Indonesia · semua kampus</option>' : '<option value="">Pilih provinsi</option>'}${provinceOptions(selectedProvince)}`;
const requiredLabel = label => `${label}<span class="required-mark" aria-hidden="true">*</span>`;
function visibleProducts() {
  let items = [...products];
  if (state.showSaved) items = items.filter(item => state.saved.has(String(item.id)));
  if (state.query) items = items.filter(item => `${item.name} ${item.category} ${item.description}`.toLowerCase().includes(state.query));
  if (state.location !== "all") items = items.filter(item => item.province === state.location);
  if (state.priceRange === "under-100000") items = items.filter(item => item.price < 100000);
  if (state.priceRange === "100000-200000") items = items.filter(item => item.price >= 100000 && item.price < 200000);
  if (state.priceRange === "200000-500000") items = items.filter(item => item.price >= 200000 && item.price <= 500000);
  if (state.priceRange === "above-500000") items = items.filter(item => item.price > 500000);
  return items;
}
function renderProducts() {
  const items = visibleProducts();
  grid.innerHTML = items.slice(0, state.visibleCount).map(item => {
    const isSaved = state.saved.has(String(item.id));
    return `<article class="product-card" data-id="${item.id}" tabindex="0" aria-label="Lihat ${escapeHtml(item.name)}"><div class="product-image"><img src="${item.image}" alt="${escapeHtml(item.name)}" loading="lazy" /><span class="condition-tag">${escapeHtml(item.condition)}</span><button class="favorite-button ${isSaved ? "saved" : ""}" data-favorite="${item.id}" aria-label="${isSaved ? "Hapus dari" : "Simpan ke"} favorit">${icon("heart")}</button><span class="cod-tag">${icon("pin")} COD kampus</span></div><div class="product-info"><div class="product-category">${escapeHtml(item.category)}</div><h3 class="product-name">${escapeHtml(item.name)}</h3><div class="product-bottom"><span class="product-price">${money(item.price)}</span><span class="product-rating"><span class="star">★</span>${item.rating.toFixed(1)}</span></div><div class="product-location">${icon("pin")}${escapeHtml(item.location)} <span>·</span> ${escapeHtml(item.province)} <span>·</span> ${item.reviews} ulasan</div><div class="product-campus">Kampus: ${escapeHtml(item.campus || "Belum dicantumkan")}</div></div></article>`;
  }).join("");
  document.querySelector("#empty-state").hidden = items.length !== 0;
  document.querySelector("#load-more").hidden = items.length <= state.visibleCount;
  const activeFilters = [
    state.location !== "all" ? escapeHtml(state.location) : "",
    state.priceRange !== "all" ? priceFilter.selectedOptions[0].textContent : ""
  ].filter(Boolean).join(" · ");
  document.querySelector("#results-label").innerHTML = state.showSaved
    ? `Barang tersimpan <span>${items.length} barang${activeFilters ? ` · ${activeFilters}` : ""}</span>`
    : state.query
      ? `Hasil pencarian <span>${items.length} barang${activeFilters ? ` · ${activeFilters}` : ""}</span>`
      : `Barang pilihan <span>${activeFilters || "di sekitar kampus"}</span>`;
  document.querySelector("#saved-count").textContent = state.saved.size;
  translateDocument(localStorage.getItem("secondspace:language") || "id");
}
function updateLocationOptions() {
  if (state.location !== "all" && !provinces.includes(state.location)) state.location = "all";
  locationFilter.innerHTML = [
    '<option value="all">Semua provinsi di Indonesia</option>',
    ...provinces.map(province => `<option value="${escapeHtml(province)}">${escapeHtml(province)}</option>`)
  ].join("");
  locationFilter.value = state.location;
}
function openModal(content, focusSelector) { modalContent.closest(".modal")?.classList.remove("transaction-closed"); modalContent.innerHTML = content; modalBackdrop.hidden = false; document.body.style.overflow = "hidden"; if (focusSelector) modalContent.querySelector(focusSelector)?.focus(); }
function closeModal() { modalBackdrop.hidden = true; document.body.style.overflow = ""; }
function translateVisibleToast() {
  const toast = document.querySelector("#toast");
  if (!toast || !toast.classList.contains("visible")) return;
  const canonicalMessage = reverseNotificationTranslations[state.toastMessage] || state.toastMessage;
  toast.textContent = currentLanguage === "en"
    ? (notificationTranslations[canonicalMessage] || canonicalMessage)
    : canonicalMessage;
}
function showToast(message) {
  const toast = document.querySelector("#toast");
  state.toastMessage = reverseNotificationTranslations[message] || message;
  toast.classList.add("visible");
  translateVisibleToast();
  clearTimeout(state.toastTimer);
  state.toastTimer = setTimeout(() => toast.classList.remove("visible"), 2600);
}
function escapeHtml(value) { return String(value).replace(/[&<>"']/g, character => ({ "&": "&amp;", "<": "&lt;", ">": "&gt;", '"': "&quot;", "'": "&#39;" })[character]); }
function profileAvatarImageMarkup(userId) {
  const id = Number(userId);
  return Number.isSafeInteger(id) && id > 0
    ? `<img class="profile-avatar-image" src="api.php?resource=profile_avatar&amp;id=${id}" alt="" loading="lazy">`
    : "";
}
function renderUserAvatar(userId, name) {
  const initial = String(name).trim().charAt(0).toLocaleUpperCase("id");
  return `<span class="seller-avatar" aria-hidden="true">${profileAvatarImageMarkup(userId)}${escapeHtml(initial)}</span>`;
}
const userInitial = currentUser.name.trim().charAt(0).toLocaleUpperCase("id");
const profileAvatar = document.querySelector("#open-profile");
profileAvatar.title = `Profil ${currentUser.name}`;
document.addEventListener("error", event => {
  const image = event.target;
  if (image instanceof HTMLImageElement && image.classList.contains("profile-avatar-image")) {
    image.remove();
  }
}, true);
if (currentUser.hasProfilePhoto) {
  fetch(`api.php?resource=profile_avatar&id=${currentUser.id}`, { cache: "no-store" })
    .then(response => response.ok ? response.blob() : null)
    .then(blob => {
      if (!blob) {
        profileAvatar.innerHTML = `<span>${escapeHtml(userInitial)}</span>`;
        return;
      }
      const url = URL.createObjectURL(blob);
      profileAvatar.innerHTML = `<img src="${url}" alt="Foto profil ${escapeHtml(currentUser.name)}">`;
    })
    .catch(() => {
      profileAvatar.innerHTML = `<span>${escapeHtml(userInitial)}</span>`;
    });
}
function openDetail(id) {
  const item = products.find(product => String(product.id) === String(id)); if (!item) return;
  const chatAction = item.listing_id
    ? `<button class="primary-action" data-chat="${item.listing_id}">${icon("chat")} Tanya penjual</button>`
    : `<button class="primary-action" type="button" disabled title="Chat tersedia untuk barang yang dipasang oleh akun terdaftar">${icon("chat")} Chat belum tersedia</button>`;
  const detailSaved = state.saved.has(String(item.id));
  const sellerReviewAction = item.can_review_seller
    ? `<a class="seller-review-action" href="profile.php?id=${Number(item.seller_user_id)}&amp;tab=reviews#seller-review">Tambahkan ulasan</a>`
    : "";
  const sellerProfile = item.seller_user_id
    ? `<a class="seller-profile-link" href="profile.php?id=${Number(item.seller_user_id)}">${renderUserAvatar(item.seller_user_id, item.seller)}<span><strong>${escapeHtml(item.seller)}</strong><small>Mahasiswa · <span class="star">★</span> ${item.rating.toFixed(1)} (${item.reviews} ulasan)</small></span></a>`
    : `<span class="seller-profile-link">${renderUserAvatar(null, item.seller)}<span><strong>${escapeHtml(item.seller)}</strong><small>Mahasiswa · <span class="star">★</span> ${item.rating.toFixed(1)} (${item.reviews} ulasan)</small></span></span>`;
  modalContent.innerHTML = `<div class="detail-view"><div class="detail-image"><img src="${item.image}" alt="${escapeHtml(item.name)}" /></div><div class="detail-copy"><div class="detail-category">${escapeHtml(item.category)} <span>·</span> ${escapeHtml(item.condition)}</div><h2 class="detail-title" id="modal-title">${escapeHtml(item.name)}</h2><div class="detail-price">${money(item.price)}</div><p class="detail-description">${escapeHtml(item.description)}</p><div class="detail-meta"><div class="meta-item">Kampus penjual<strong>${escapeHtml(item.campus || "Belum dicantumkan")}</strong></div><div class="meta-item">Lokasi COD<strong>${icon("pin")} ${escapeHtml(item.location)}, ${escapeHtml(item.province)}</strong></div><div class="meta-item">Metode transaksi<strong>COD sekitar kampus</strong></div></div><div class="seller-row">${sellerProfile}<span class="seller-rating">${item.rating.toFixed(1)} ★ · ${item.reviews} ulasan penjual ${sellerReviewAction}</span></div><div class="detail-actions">${chatAction}<button class="secondary-action ${detailSaved ? "saved" : ""}" data-detail-save="${item.id}" aria-label="${detailSaved ? "Hapus dari favorit" : "Simpan barang"}">${icon("heart")}</button></div></div></div>`;
  modalBackdrop.hidden = false; document.body.style.overflow = "hidden";
}
function openSellForm() {
  openModal(`
    <div class="modal-heading"><div class="eyebrow">BARANGMU PUNYA CERITA BARU</div><h2 id="modal-title">Pasang barang</h2><p>Semua kolom wajib diisi.</p></div>
    <form class="sell-form" id="sell-form">
      <div class="form-field full"><span>${requiredLabel("Foto barang")}</span><label class="upload-box" id="upload-box" for="item-photo">${icon("camera")}<span id="upload-label">Pilih foto dari perangkatmu</span><img class="upload-preview" id="upload-preview" alt="Pratinjau foto" hidden /><input type="file" id="item-photo" name="photo" accept="image/jpeg,image/png,image/webp" required /></label></div>
      <label class="form-field full"><span>${requiredLabel("Nama barang")}</span><input name="name" required maxlength="60" placeholder="Contoh: Meja belajar lipat" /></label>
      <label class="form-field full"><span>${requiredLabel("Nama kampus")}</span><input name="campus" required maxlength="120" autocomplete="organization" value="${escapeHtml(currentUser.campus)}" placeholder="Contoh: Universitas Indonesia" /></label>
      <label class="form-field full"><span>${requiredLabel("Provinsi kampus")}</span><select name="province" required>${provinceSelectOptions("Jawa Barat")}</select></label>
      <label class="form-field"><span>${requiredLabel("Kategori")}</span><select name="category" required><option value="">Pilih kategori</option><option value="Pakaian">Pakaian</option><option value="Buku">Buku</option><option value="Elektronik">Elektronik</option><option value="Perlengkapan kos">Perlengkapan kos</option><option value="Kuliah">Kuliah</option><option value="Lainnya">Lainnya</option></select></label>
      <label class="form-field"><span>${requiredLabel("Kondisi")}</span><select name="condition" required><option value="">Pilih kondisi</option><option value="Like new">Like new</option><option value="Sangat baik">Sangat baik</option><option value="Bekas baik">Bekas baik</option></select></label>
      <label class="form-field"><span>${requiredLabel("Harga (Rp)")}</span><input name="price" type="number" min="1000" required placeholder="50000" /></label>
      <label class="form-field"><span>${requiredLabel("Lokasi COD")}</span><input name="location" required maxlength="80" placeholder="Kota, area, atau kampus" /></label>
      <label class="form-field full"><span>${requiredLabel("Deskripsi")}</span><textarea name="description" required maxlength="300" placeholder="Ceritakan kondisi dan detail barangmu..."></textarea></label>
      <button class="form-submit" type="submit">Terbitkan barang ${icon("arrow")}</button>
    </form>`, "input[name=name]");
  translateDocument(localStorage.getItem("secondspace:language") || "id");
}
async function loadMarketplaceListings() {
  try {
    const [legacyResult, listingResult] = await Promise.all([
      requestApi("products"),
      requestApi("listings")
    ]);
    const legacyProducts = legacyResult.data.map(item => ({
      ...item,
      province: "Jawa Barat",
      campus: ""
    }));
    products.splice(0, products.length, ...legacyProducts, ...listingResult.data);
    state.visibleCount = Math.max(state.visibleCount, products.length);
    updateLocationOptions();
    renderProducts();
  } catch (error) {
    showToast(error instanceof Error ? error.message : "Listing tidak dapat dimuat.");
  }
}

async function openChat(listingId) {
  try {
    const result = await requestApi("conversations", { method: "POST", body: { listing_id: listingId } });
    await openConversation(Number(result.data.conversation_id));
  } catch (error) {
    showToast(error instanceof Error ? error.message : "Chat tidak dapat dibuka.");
  }
}

function renderMessage(message, currentConversationId) {
  const isMine = message.sender_id === currentUser.id;
  const photo = message.image
    ? `<img class="message-image" src="${message.image}" alt="Foto yang dikirim ${escapeHtml(message.sender_name)}" loading="lazy"><button class="message-report-button" type="button" data-report-message="${message.id}" data-conversation-id="${currentConversationId}">Laporkan foto</button>`
    : "";
  const timestamp = new Date(`${String(message.created_at).replace(" ", "T")}Z`);
  const localTime = new Intl.DateTimeFormat(currentLanguage === "en" ? "en-US" : "id-ID", {
    dateStyle: "medium",
    timeStyle: "short"
  }).format(timestamp);
  return `<article class="message-bubble ${isMine ? "mine" : ""}"><span class="message-sender">${isMine ? "Kamu" : escapeHtml(message.sender_name)}</span>${message.body ? `<p>${escapeHtml(message.body)}</p>` : ""}${photo}<time>${escapeHtml(localTime)}</time></article>`;
}

async function openConversation(conversationId) {
  try {
    const [threadResult, messageResult] = await Promise.all([
      requestApi("conversations", { query: `&id=${conversationId}` }),
      requestApi("messages", { query: `&conversation_id=${conversationId}` })
    ]);
    const conversation = threadResult.data;
    const messages = messageResult.data;
    const isBuyer = Number(conversation.buyer_id) === currentUser.id;
    const otherUser = isBuyer ? conversation.seller_name : conversation.buyer_name;
    const otherUserId = isBuyer ? Number(conversation.seller_id) : Number(conversation.buyer_id);
    const closed = conversation.status !== "open";
    const ratingPanel = closed && isBuyer && conversation.completed_by !== null
      ? conversation.seller_rating === null
        ? `<form class="seller-rating-form" id="seller-rating-form" data-conversation-id="${conversationId}"><fieldset><legend>Beri rating untuk penjual</legend><div class="seller-rating-choices">${[1, 2, 3, 4, 5].map(rating => `<label><input type="radio" name="rating" value="${rating}" required><span aria-hidden="true">★</span><span class="sr-only">${rating} bintang</span></label>`).join("")}</div></fieldset><button type="submit">Kirim rating</button></form>`
        : `<p class="seller-rating-submitted" role="status">Rating kamu: ${"★".repeat(Number(conversation.seller_rating))}${"☆".repeat(5 - Number(conversation.seller_rating))}</p>`
      : "";
    const messageList = messages.length
      ? messages.map(message => renderMessage(message, conversationId)).join("")
      : '<p class="chat-empty">Belum ada pesan. Mulai obrolan dengan sopan, ya.</p>';
    openModal(`<div class="chat-view"><div class="chat-person"><span class="seller-avatar">${escapeHtml(otherUser.charAt(0).toLocaleUpperCase("id"))}</span><span><h2 id="modal-title">${escapeHtml(otherUser)}</h2><p>${escapeHtml(conversation.listing_name)} · ${money(Number(conversation.price))}</p></span></div><div class="chat-safety-actions"><button type="button" data-report-user="${conversationId}" data-conversation-id="${conversationId}">Laporkan akun</button></div><div class="message-list" id="message-list">${messageList}</div>${closed ? `<div class="chat-closed">Transaksi selesai. Chat ini sudah ditutup.</div>${ratingPanel}` : `<form class="chat-compose" id="chat-form" data-conversation-id="${conversationId}"><input name="message" maxlength="2000" placeholder="Tulis pesan..." autocomplete="off"><label class="chat-image-picker" title="Kirim foto"><input type="file" name="image" accept="image/jpeg,image/png,image/webp" aria-label="Pilih foto untuk dikirim">${icon("camera")}</label><button type="button" data-send-message aria-label="Kirim pesan">${icon("arrow")}</button></form><button class="transaction-report-button" type="button" data-complete-conversation="${conversationId}">Tandai transaksi selesai</button><p class="transaction-report-note">Saat salah satu pihak mengonfirmasi transaksi selesai, chat langsung ditutup.</p>`}</div>`);
    modalContent.closest(".modal")?.classList.toggle("transaction-closed", closed);
    const chatAvatar = modalContent.querySelector(".chat-person .seller-avatar");
    if (chatAvatar) chatAvatar.insertAdjacentHTML("afterbegin", profileAvatarImageMarkup(otherUserId));
    const list = modalContent.querySelector("#message-list");
    list.scrollTop = list.scrollHeight;
  } catch (error) {
    showToast(error instanceof Error ? error.message : "Chat tidak dapat dimuat.");
  }
}

async function sendChatMessage(form) {
  const input = form.elements.message;
  const photo = form.elements.image.files[0];
  const message = input.value.trim();
  if (!message && !photo) {
    showToast("Tulis pesan atau pilih foto sebelum mengirim.");
    return;
  }
  const submit = form.querySelector('[data-send-message]');
  submit.disabled = true;
  try {
    const body = { body: message };
    if (photo) {
      if (photo.size > 2_000_000 || !["image/jpeg", "image/png", "image/webp"].includes(photo.type)) {
        throw new Error("Pilih foto JPEG, PNG, atau WebP maksimal 2 MB.");
      }
      body.image = await imageFileToDataUrl(photo);
    }
    await requestApi("messages", {
      method: "POST",
      query: `&conversation_id=${form.dataset.conversationId}`,
      body
    });
    await openConversation(Number(form.dataset.conversationId));
  } catch (error) {
    submit.disabled = false;
    showToast(error instanceof Error ? error.message : "Pesan tidak berhasil dikirim.");
  }
}

async function openInbox() {
  try {
    const result = await requestApi("conversations");
    const conversations = result.data;
    const rows = conversations.length
      ? conversations.map(conversation => {
        const isBuyer = Number(conversation.buyer_id) === currentUser.id;
        const otherUser = isBuyer ? conversation.seller_name : conversation.buyer_name;
        const otherUserId = isBuyer ? Number(conversation.seller_id) : Number(conversation.buyer_id);
        const status = conversation.status === "open" ? "Chat aktif" : "Transaksi selesai";
        return `<button class="inbox-row" type="button" data-open-conversation="${conversation.id}">${renderUserAvatar(otherUserId, otherUser)}<span><strong>${escapeHtml(otherUser)}</strong><small>${escapeHtml(conversation.listing_name)} · ${status}</small></span><span aria-hidden="true">›</span></button>`;
      }).join("")
      : '<p class="chat-empty">Belum ada chat. Mulai dari barang yang dipasang akun anggota.</p>';
    openModal(`<div class="modal-heading"><div class="eyebrow">PESANMU</div><h2 id="modal-title">Chat dengan pembeli & penjual</h2><p>Percakapan tersimpan di akunmu.</p></div><div class="inbox-list">${rows}</div>`);
  } catch (error) {
    showToast(error instanceof Error ? error.message : "Daftar chat tidak dapat dimuat.");
  }
}

function openReportForm(conversationId, messageId = "") {
  const imageReason = messageId ? '<option value="inappropriate_image" selected>Foto tidak pantas</option>' : "";
  openModal(`<div class="modal-heading"><div class="eyebrow">KEAMANAN KOMUNITAS</div><h2 id="modal-title">Laporkan ${messageId ? "foto" : "akun"}</h2><p>Laporan hanya dapat dilihat oleh admin. Jangan sertakan data sensitif.</p></div><form class="report-form" id="report-form" data-conversation-id="${conversationId}" data-message-id="${messageId}"><label class="form-field full"><span>Alasan laporan</span><select name="reason" required><option value="">Pilih alasan</option>${imageReason}<option value="harassment">Pelecehan atau pesan tidak pantas</option><option value="fraud">Dugaan penipuan</option><option value="other">Lainnya</option></select></label><label class="form-field full"><span>Ceritakan singkat</span><textarea name="details" maxlength="1000" required placeholder="Jelaskan apa yang perlu diperiksa admin..."></textarea></label><button class="form-submit" type="submit">Kirim laporan</button></form>`);
}

async function completeConversation(conversationId, button) {
  const english = currentLanguage === "en";
  const confirmed = await window.showSecondSpaceConfirmation({
    title: english ? "Mark transaction complete?" : "Tandai transaksi selesai?",
    message: english
      ? "The chat will close for both the buyer and seller."
      : "Chat akan langsung ditutup untuk pembeli dan penjual.",
    cancelLabel: english ? "Cancel" : "Batal",
    confirmLabel: english ? "Mark complete" : "Tandai selesai"
  });
  if (!confirmed) return;
  button.disabled = true;
  try {
    await requestApi("conversations", {
      method: "POST",
      body: { action: "complete", conversation_id: conversationId }
    });
    showToast("Transaksi selesai dan chat sudah ditutup.");
    await openConversation(conversationId);
  } catch (error) {
    button.disabled = false;
    showToast(error instanceof Error ? error.message : "Transaksi tidak dapat diselesaikan.");
  }
}
grid.addEventListener("click", event => { const favorite = event.target.closest("[data-favorite]"); if (favorite) { event.stopPropagation(); const id = favorite.dataset.favorite; state.saved.has(id) ? state.saved.delete(id) : state.saved.add(id); persistSavedItems(); renderProducts(); return; } const card = event.target.closest(".product-card"); if (card) openDetail(card.dataset.id); });
grid.addEventListener("keydown", event => { if ((event.key === "Enter" || event.key === " ") && event.target.matches(".product-card")) { event.preventDefault(); openDetail(event.target.dataset.id); } });
document.querySelector("#search-input").addEventListener("input", event => { state.query = event.target.value.trim().toLowerCase(); setCatalogView(false); renderProducts(); });
filterToggle.addEventListener("click", () => {
  const isExpanded = filterToggle.getAttribute("aria-expanded") === "true";
  filterToggle.setAttribute("aria-expanded", String(!isExpanded));
  filterPanel.hidden = isExpanded;
});
locationFilter.addEventListener("change", event => {
  state.location = event.target.value;
  renderProducts();
});
priceFilter.addEventListener("change", event => {
  state.priceRange = event.target.value;
  renderProducts();
});
document.querySelector("#load-more").addEventListener("click", () => { state.visibleCount = products.length; renderProducts(); });
document.querySelector("#clear-filters").addEventListener("click", () => { state.query = ""; state.location = "all"; state.priceRange = "all"; setCatalogView(false); document.querySelector("#search-input").value = ""; locationFilter.value = "all"; priceFilter.value = "all"; renderProducts(); });
document.querySelector("#reset-empty").addEventListener("click", () => document.querySelector("#clear-filters").click());
document.querySelector("#saved-nav").addEventListener("click", () => { setCatalogView(!state.showSaved); renderProducts(); document.querySelector("#barang").scrollIntoView({ behavior: "smooth" }); });
document.querySelector("#explore-nav").addEventListener("click", event => {
  event.preventDefault();
  setCatalogView(false);
  renderProducts();
  document.querySelector("#barang").scrollIntoView({ behavior: "smooth" });
});
document.querySelector("#view-all").addEventListener("click", event => { event.preventDefault(); setCatalogView(false); state.visibleCount = products.length; document.querySelector("#clear-filters").click(); document.querySelector("#barang").scrollIntoView({ behavior: "smooth" }); });
document.querySelector("#open-sell").addEventListener("click", openSellForm); document.querySelector("#banner-sell").addEventListener("click", openSellForm);
document.querySelector("#modal-close").addEventListener("click", closeModal); modalBackdrop.addEventListener("click", event => { if (event.target === modalBackdrop) closeModal(); }); document.addEventListener("keydown", event => { if (event.key === "Escape" && !modalBackdrop.hidden) closeModal(); });
modalContent.addEventListener("click", event => {
  const chat = event.target.closest("[data-chat]"); if (chat) { openChat(Number(chat.dataset.chat)); return; }
  const sendMessage = event.target.closest("[data-send-message]");
  if (sendMessage) {
    event.preventDefault();
    const form = sendMessage.closest("#chat-form");
    if (form) sendChatMessage(form);
    return;
  }
  const inboxRow = event.target.closest("[data-open-conversation]"); if (inboxRow) { openConversation(Number(inboxRow.dataset.openConversation)); return; }
  const reportUser = event.target.closest("[data-report-user]"); if (reportUser) { openReportForm(Number(reportUser.dataset.conversationId)); return; }
  const reportMessage = event.target.closest("[data-report-message]"); if (reportMessage) { openReportForm(Number(reportMessage.dataset.conversationId), Number(reportMessage.dataset.reportMessage)); return; }
  const complete = event.target.closest("[data-complete-conversation]"); if (complete) { completeConversation(Number(complete.dataset.completeConversation), complete); return; }
  const save = event.target.closest("[data-detail-save]"); if (save) { const id = save.dataset.detailSave; state.saved.has(id) ? state.saved.delete(id) : state.saved.add(id); persistSavedItems(); const isSaved = state.saved.has(id); renderProducts(); save.classList.toggle("saved", isSaved); showToast(isSaved ? "Barang disimpan ke favorit." : "Barang dihapus dari favorit."); return; }
  const rating = event.target.closest("[data-rating]"); if (rating) { state.selectedRating = Number(rating.dataset.rating); modalContent.querySelectorAll(".review-star").forEach(star => star.classList.toggle("active", Number(star.dataset.rating) <= state.selectedRating)); }
});
modalContent.addEventListener("change", event => {
  if (event.target.id === "item-photo" && event.target.files[0]) {
    const preview = modalContent.querySelector("#upload-preview");
    preview.src = URL.createObjectURL(event.target.files[0]);
    preview.hidden = false;
    modalContent.querySelector("#upload-label").textContent = event.target.files[0].name;
    return;
  }
  if (event.target.matches('input[name="image"]')) {
    const file = event.target.files[0];
    if (file && file.size > 2_000_000) {
      event.target.value = "";
      const label = modalContent.querySelector(".chat-image-picker");
      if (label) {
        label.title = "Kirim foto";
        label.classList.remove("has-file");
      }
      showToast("Ukuran foto maksimal 2 MB.");
      return;
    }
    const label = modalContent.querySelector(".chat-image-picker");
    if (label) {
      label.title = file ? `Foto terpilih: ${file.name}` : "Kirim foto";
      label.classList.toggle("has-file", Boolean(file));
    }
  }
});
modalContent.addEventListener("submit", async event => {
  event.preventDefault();
  if (event.target.id === "seller-rating-form") {
    const form = event.target;
    const submit = form.querySelector('[type="submit"]');
    const rating = Number(new FormData(form).get("rating"));
    if (!Number.isInteger(rating) || rating < 1 || rating > 5) {
      showToast("Pilih rating dari 1 sampai 5.");
      return;
    }
    submit.disabled = true;
    try {
      await requestApi("conversations", {
        method: "POST",
        body: { action: "review", conversation_id: Number(form.dataset.conversationId), rating }
      });
      await openConversation(Number(form.dataset.conversationId));
      showToast("Rating penjual berhasil dikirim.");
    } catch (error) {
      submit.disabled = false;
      showToast(error instanceof Error ? error.message : "Rating tidak dapat dikirim.");
    }
  } else if (event.target.id === "sell-form") {
    const form = event.target;
    const submit = form.querySelector('[type="submit"]');
    submit.disabled = true;
    try {
      const data = new FormData(form);
      const photo = form.elements.namedItem("photo").files[0];
      if (!photo || photo.size > 2_000_000 || !["image/jpeg", "image/png", "image/webp"].includes(photo.type)) {
        throw new Error("Pilih foto JPEG, PNG, atau WebP maksimal 2 MB.");
      }
      const image = await imageFileToDataUrl(photo);
      const payload = Object.fromEntries(["name", "campus", "province", "category", "condition", "price", "location", "description"].map(key => [key, data.get(key)]));
      payload.price = Number(payload.price);
      payload.image = image;
      await requestApi("listings", { method: "POST", body: payload });
      closeModal();
      await loadMarketplaceListings();
      showToast(languageSelect?.value === "en"
        ? "Your item was submitted and is waiting for admin approval."
        : "Barang berhasil diajukan dan sedang menunggu persetujuan admin.");
    } catch (error) {
      submit.disabled = false;
      showToast(error instanceof Error ? error.message : "Barang tidak berhasil dipasang.");
    }
  } else if (event.target.id === "chat-form") {
    await sendChatMessage(event.target);
  } else if (event.target.id === "report-form") {
    const form = event.target;
    const submit = form.querySelector('[type="submit"]');
    submit.disabled = true;
    try {
      await requestApi("reports", {
        method: "POST",
        body: {
          conversation_id: Number(form.dataset.conversationId),
          message_id: form.dataset.messageId ? Number(form.dataset.messageId) : undefined,
          reason: form.elements.reason.value,
          details: form.elements.details.value.trim()
        }
      });
      await openConversation(Number(form.dataset.conversationId));
      showToast("Laporan terkirim ke admin untuk ditinjau.");
    } catch (error) {
      submit.disabled = false;
      showToast(error instanceof Error ? error.message : "Laporan tidak berhasil dikirim.");
    }
  }
});
renderProducts();
updateLocationOptions();
loadMarketplaceListings();
const sellOnLoadUrl = new URL(window.location.href);
if (sellOnLoadUrl.searchParams.get("sell") === "1") {
  sellOnLoadUrl.searchParams.delete("sell");
  window.history.replaceState(null, "", sellOnLoadUrl);
  openSellForm();
}