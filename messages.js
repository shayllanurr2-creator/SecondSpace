const currentUser = JSON.parse(document.body.dataset.user);
const csrfToken = document.body.dataset.csrf;
const layout = document.querySelector(".messages-layout");
const inboxList = document.querySelector("#inbox-list");
const inboxCount = document.querySelector("#inbox-count");
const inboxUnreadTotal = document.querySelector("#inbox-unread-total");
const inboxSearch = document.querySelector("#inbox-search");
const threadPanel = document.querySelector("#thread-panel");
const notice = document.querySelector("#messages-notice");
const pageHeading = document.querySelector("#messages-page-heading");
const pageBackButton = document.querySelector("#messages-back-button");
document.addEventListener("error", event => {
  const image = event.target;
  if (image instanceof HTMLImageElement && (image.classList.contains("inbox-avatar-image") || image.classList.contains("profile-avatar-image"))) {
    image.remove();
  }
}, true);
let conversations = [];
let selectedConversationId = null;
let currentLanguage = "id";

try {
  currentLanguage = localStorage.getItem("secondspace:language") === "en" ? "en" : "id";
} catch (_) {}

function messageText(indonesian, english) {
  return currentLanguage === "en" ? english : indonesian;
}

const notificationTranslations = {
  "Permintaan tidak dapat diproses.": "The request could not be processed.",
  "Percakapan tidak ditemukan.": "Conversation not found.",
  "Pesan tidak ditemukan.": "Message not found.",
  "Rating hanya dapat diberikan setelah transaksi selesai.": "A rating can only be submitted after the transaction is complete.",
  "Kamu sudah memberi rating untuk transaksi ini.": "You have already rated this transaction.",
  "Hanya pembeli yang dapat memberi rating kepada penjual.": "Only the buyer can rate the seller.",
  "Percakapan tidak valid.": "Invalid conversation.",
  "Pesan tidak valid.": "Invalid message.",
  "Pesan tidak berhasil disimpan.": "Message could not be saved.",
  "Pilih foto di chat yang ingin dilaporkan.": "Choose a photo in the chat to report.",
  "Resource tidak ditemukan.": "Resource not found.",
  "Metode tidak diizinkan.": "Method not allowed.",
  "ID pengguna tidak valid.": "Invalid user ID.",
  "Akses hanya untuk admin.": "Admin access required.",
  "Kamu tidak dapat memulai chat pada barangmu sendiri.": "You cannot start a chat about your own item.",
  "Barang tidak tersedia untuk chat.": "This item is not available for chat.",
  "Barang tidak valid.": "Invalid item.",
  "Percakapan atau rating tidak valid.": "Invalid conversation or rating.",
  "Transaksi ini sudah selesai dan chat telah ditutup.": "This transaction is already complete and the chat is closed.",
  "Transaksi ini sudah selesai.": "This transaction is already complete.",
  "Silakan masuk terlebih dahulu.": "Please sign in first.",
  "Sesi keamanan tidak valid. Muat ulang halaman lalu coba lagi.": "Your security session is invalid. Reload the page and try again.",
  "Foto harus berupa JPEG, PNG, atau WebP dengan ukuran maksimal 2 MB.": "Photos must be JPEG, PNG, or WebP and no larger than 2 MB.",
  "Ukuran foto maksimal 2 MB.": "Photos can be up to 2 MB.",
  "Isi file foto tidak valid.": "The photo file is invalid.",
  "ID percakapan tidak valid.": "Invalid conversation ID.",
  "Chat sudah ditutup karena transaksi selesai.": "This chat is closed because the transaction is complete.",
  "Pesan harus berupa teks.": "The message must be text.",
  "Pesan maksimal 2.000 karakter.": "Messages can be up to 2,000 characters.",
  "Isi pesan atau lampirkan foto.": "Write a message or attach a photo.",
  "Pilih alasan laporan yang valid.": "Choose a valid report reason.",
  "Pesan yang dilaporkan tidak valid.": "Invalid reported message.",
  "Kamu hanya dapat melaporkan pesan dari lawan bicara.": "You can only report messages from the other person.",
  "Pesan yang dipilih tidak berisi foto.": "The selected message does not contain a photo.",
  "Server memberikan respons yang tidak dapat dibaca.": "The server returned an unreadable response.",
  "Tulis pesan atau pilih foto sebelum mengirim.": "Write a message or choose a photo before sending.",
  "Pesan terkirim, tetapi daftar percakapan tidak dapat diperbarui.": "Message sent, but the conversation list could not be updated.",
  "Pesan tidak berhasil dikirim.": "Message could not be sent.",
  "Percakapan tidak dapat dimuat.": "Conversation could not be loaded.",
  "Pilih foto JPEG, PNG, atau WebP maksimal 2 MB.": "Choose a JPEG, PNG, or WebP photo up to 2 MB.",
  "Transaksi selesai dan chat sudah ditutup.": "Transaction complete and chat closed.",
  "Transaksi tidak dapat diselesaikan.": "Transaction could not be completed.",
  "Laporan terkirim ke admin untuk ditinjau.": "Report sent to the admin for review.",
  "Laporan tidak berhasil dikirim.": "Report could not be sent.",
  "Pilih rating dari 1 sampai 5.": "Choose a rating from 1 to 5.",
  "Rating penjual berhasil dikirim.": "Seller rating submitted.",
  "Rating tidak dapat dikirim.": "Rating could not be submitted.",
  "Daftar percakapan tidak dapat dimuat.": "The conversation list could not be loaded."
};
const reverseNotificationTranslations = Object.fromEntries(
  Object.entries(notificationTranslations).map(([indonesian, english]) => [english, indonesian])
);

function localizeThreadUi() {
  if (currentLanguage !== "en") return;
  const setText = (selector, value) => {
    const element = threadPanel.querySelector(selector);
    if (element) element.textContent = value;
  };
  const setLabelText = (selector, value) => {
    const element = threadPanel.querySelector(selector);
    if (element?.firstChild?.nodeType === Node.TEXT_NODE) element.firstChild.textContent = value;
  };
  setText("[data-back-inbox]", "← Messages");
  setText(".thread-listing-label", "ITEM YOU ASKED ABOUT");
  setText(".chat-closed", "Transaction complete. This chat is closed.");
  setText(".seller-rating-form legend", "Rate the seller");
  setText(".seller-rating-form > button", "Submit rating");
  const submittedRating = threadPanel.querySelector(".seller-rating-submitted");
  if (submittedRating) submittedRating.textContent = submittedRating.textContent.replace("Rating kamu:", "Your rating:");
  setText(".transaction-report-button", "Mark transaction complete");
  setText(".transaction-report-note", "When either person confirms the transaction, this chat closes for both buyer and seller.");
  const reportTitle = threadPanel.querySelector("#report-title");
  if (reportTitle) reportTitle.textContent = reportTitle.textContent.replace("Laporkan", "Report");
  setText("#report-form button[type='submit']", "Submit report");
  setLabelText("#report-form label", "Reason for report");
  setLabelText("#report-form label:nth-of-type(2)", "Briefly describe the issue");
  setText("#report-form option[value='other']", "Other");
  setText("#report-form option[value='harassment']", "Harassment or inappropriate messages");
  setText("#report-form option[value='fraud']", "Suspected fraud");
  setText("#report-form option[value='inappropriate_image']", "Inappropriate photo");

  const reportButton = threadPanel.querySelector("[data-report-user]");
  if (reportButton) {
    reportButton.setAttribute("aria-label", "Report account");
    reportButton.title = "Report account";
  }
  const reportClose = threadPanel.querySelector("[data-close-report]");
  if (reportClose) reportClose.setAttribute("aria-label", "Close report form");
  const preview = threadPanel.querySelector("#chat-photo-preview img");
  if (preview) preview.alt = "Preview of the photo to send";
  const removePhoto = threadPanel.querySelector("[data-cancel-photo]");
  if (removePhoto) removePhoto.setAttribute("aria-label", "Remove photo");
  const messageInput = threadPanel.querySelector('#chat-form input[name="message"]');
  if (messageInput) {
    messageInput.placeholder = "Write a message...";
    messageInput.setAttribute("aria-label", "Write a message");
  }
  const imageLabel = threadPanel.querySelector(".chat-image-picker");
  if (imageLabel) imageLabel.title = "Send a photo";
  const imageInput = threadPanel.querySelector('.chat-image-picker input[type="file"]');
  if (imageInput) imageInput.setAttribute("aria-label", "Choose a photo");
  const sendButton = threadPanel.querySelector("[data-send-message]");
  if (sendButton) sendButton.setAttribute("aria-label", "Send message");
  threadPanel.querySelectorAll(".seller-rating-choices .sr-only").forEach(element => {
    element.textContent = element.textContent.replace(" bintang", " stars");
  });

  const reasonLabel = threadPanel.querySelector("#report-form label");
  if (reasonLabel?.firstChild?.nodeType === Node.TEXT_NODE) reasonLabel.firstChild.textContent = "Reason for report";
  const reasonOptions = {
    other: "Other",
    harassment: "Harassment or inappropriate messages",
    fraud: "Suspected fraud",
    inappropriate_image: "Inappropriate photo"
  };
  threadPanel.querySelectorAll("#report-form select option").forEach(option => {
    if (reasonOptions[option.value]) option.textContent = reasonOptions[option.value];
  });
  const detailsLabel = threadPanel.querySelector("#report-form label:nth-of-type(2)");
  if (detailsLabel?.firstChild?.nodeType === Node.TEXT_NODE) detailsLabel.firstChild.textContent = "Briefly describe the issue";
  const details = threadPanel.querySelector("#report-form textarea");
  if (details) details.placeholder = "Explain what the admin should review...";
}

function escapeHtml(value) {
  return String(value).replace(/[&<>"']/g, character => ({
    "&": "&amp;", "<": "&lt;", ">": "&gt;", '"': "&quot;", "'": "&#39;"
  })[character]);
}

function attachProfileAvatar(avatar, userId) {
  const id = Number(userId);
  if (!avatar || !Number.isSafeInteger(id) || id < 1) return;
  const image = document.createElement("img");
  image.className = "profile-avatar-image";
  image.alt = "";
  image.loading = "lazy";
  image.src = `api.php?resource=profile_avatar&id=${id}`;
  avatar.prepend(image);
}

function money(value) {
  return `Rp${new Intl.NumberFormat("id-ID").format(value)}`;
}

function showNotice(message, success = false) {
  notice.dataset.message = reverseNotificationTranslations[message] || message;
  notice.textContent = currentLanguage === "en"
    ? (notificationTranslations[notice.dataset.message] || notice.dataset.message)
    : notice.dataset.message;
  notice.classList.toggle("success", success);
  notice.hidden = false;
}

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
    throw new Error(notificationTranslations["Server memberikan respons yang tidak dapat dibaca."]);
  }
  if (!response.ok) {
    const message = result.error || "Permintaan tidak dapat diproses.";
    throw new Error(currentLanguage === "en" ? (notificationTranslations[message] || message) : message);
  }
  return result;
}

function emptyThread() {
  layout.classList.remove("has-selection", "transaction-closed");
  pageHeading.textContent = messageText("Semua pesan", "All messages");
  pageBackButton.hidden = true;
  threadPanel.innerHTML = `<div class="thread-empty"><span class="thread-empty-mark">↗</span><h2>${messageText("Pilih percakapan", "Choose a conversation")}</h2><p>${messageText("Pilih pesan di sebelah kiri untuk melihat obrolan.", "Choose a message on the left to view the conversation.")}</p></div>`;
}

function inboxDateLabel(value) {
  if (!value) return "";
  const timestamp = new Date(`${String(value).replace(" ", "T")}Z`);
  if (Number.isNaN(timestamp.getTime())) return "";
  const today = new Date();
  const yesterday = new Date(today);
  yesterday.setDate(today.getDate() - 1);
  const sameDate = (first, second) => first.getFullYear() === second.getFullYear()
    && first.getMonth() === second.getMonth()
    && first.getDate() === second.getDate();
  if (sameDate(timestamp, today)) {
    return new Intl.DateTimeFormat(currentLanguage === "en" ? "en-US" : "id-ID", {
      hour: "2-digit",
      minute: "2-digit"
    }).format(timestamp);
  }
  if (sameDate(timestamp, yesterday)) return messageText("Kemarin", "Yesterday");
  return new Intl.DateTimeFormat(currentLanguage === "en" ? "en-US" : "id-ID", {
    weekday: "short"
  }).format(timestamp);
}

function renderInbox() {
  const unreadTotal = conversations.reduce((total, conversation) => total + Number(conversation.unread_count || 0), 0);
  inboxCount.textContent = String(conversations.length);
  inboxUnreadTotal.textContent = `${unreadTotal} ${messageText("pesan baru", "new messages")}`;
  if (!conversations.length) {
    inboxList.innerHTML = `<p class="chat-empty">${messageText("Mulai percakapan dan temui barangmu.", "Start a conversation and find your item.")}</p>`;
    return;
  }
  const query = inboxSearch.value.trim().toLocaleLowerCase(currentLanguage === "en" ? "en" : "id");
  const filteredConversations = conversations.filter(conversation => {
    const isBuyer = Number(conversation.buyer_id) === currentUser.id;
    const otherUser = isBuyer ? conversation.seller_name : conversation.buyer_name;
    return `${otherUser} ${conversation.listing_name} ${conversation.last_message || ""}`
      .toLocaleLowerCase(currentLanguage === "en" ? "en" : "id")
      .includes(query);
  });
  if (!filteredConversations.length) {
    inboxList.innerHTML = `<p class="chat-empty">${messageText("Tidak ada percakapan yang cocok.", "No matching conversations.")}</p>`;
    return;
  }
  inboxList.innerHTML = filteredConversations.map(conversation => {
    const isBuyer = Number(conversation.buyer_id) === currentUser.id;
    const otherUser = isBuyer ? conversation.seller_name : conversation.buyer_name;
    const otherUserId = isBuyer ? Number(conversation.seller_id) : Number(conversation.buyer_id);
    const status = conversation.status === "open" ? messageText("Chat aktif", "Active chat") : messageText("Transaksi selesai", "Transaction complete");
    const preview = conversation.last_message || status;
    const unreadCount = Number(conversation.unread_count || 0);
    const timestamp = inboxDateLabel(conversation.last_message_at || conversation.created_at);
    return `<button class="inbox-row${Number(conversation.id) === selectedConversationId ? " selected" : ""}${unreadCount > 0 ? " unread" : ""}" type="button" data-conversation="${Number(conversation.id)}" aria-current="${Number(conversation.id) === selectedConversationId ? "true" : "false"}"><span class="seller-avatar" aria-hidden="true"><img class="inbox-avatar-image" src="api.php?resource=profile_avatar&amp;id=${otherUserId}" alt="" loading="lazy">${escapeHtml(otherUser.charAt(0).toLocaleUpperCase("id"))}</span><span class="inbox-copy"><strong>${escapeHtml(otherUser)}</strong><small class="inbox-listing">${escapeHtml(conversation.listing_name)}</small><small class="inbox-preview">${escapeHtml(preview)}</small></span><span class="inbox-row-meta"><time>${escapeHtml(timestamp)}</time>${unreadCount > 0 ? `<span class="unread-badge" aria-label="${unreadCount} ${messageText("pesan belum dibaca", "unread messages")}">${unreadCount}</span>` : ""}</span></button>`;
  }).join("");
}

function renderMessage(message, conversationId) {
  const isMine = String(message.sender_id) === String(currentUser.id);
  const photo = message.image
    ? `<img class="message-image" src="${escapeHtml(message.image)}" alt="${messageText("Foto yang dikirim", "Photo sent by")} ${escapeHtml(message.sender_name)}" loading="lazy"><button class="message-report-button" type="button" data-report-message="${Number(message.id)}">${messageText("Laporkan foto", "Report photo")}</button>`
    : "";
  const receipt = isMine ? `<span class="message-status${message.read_at ? " read" : ""}" aria-label="${message.read_at ? messageText("Sudah dibaca", "Read") : messageText("Terkirim", "Sent")}">${message.read_at ? "✓✓" : "✓"}</span>` : "";
  const timestamp = new Date(`${String(message.created_at).replace(" ", "T")}Z`);
  const localTime = new Intl.DateTimeFormat(currentLanguage === "en" ? "en-US" : "id-ID", {
    dateStyle: "medium",
    timeStyle: "short"
  }).format(timestamp);
  return `<article class="message-bubble${isMine ? " mine" : ""}"><span class="message-sender">${isMine ? messageText("Saya", "Me") : escapeHtml(message.sender_name)}</span>${message.body ? `<p>${escapeHtml(message.body)}</p>` : ""}${photo}<span class="message-meta"><time>${escapeHtml(localTime)}</time>${receipt}</span></article>`;
}

async function loadConversations() {
  const result = await requestApi("conversations");
  conversations = result.data;
  renderInbox();
}

async function openConversation(conversationId, preserveNotice = false) {
  if (!preserveNotice) notice.hidden = true;
  try {
    const [threadResult, messageResult] = await Promise.all([
      requestApi("conversations", { query: `&id=${conversationId}` }),
      requestApi("messages", { query: `&conversation_id=${conversationId}` })
    ]);
    const conversation = threadResult.data;
    const messages = messageResult.data;
    selectedConversationId = Number(conversation.id);
    const isBuyer = Number(conversation.buyer_id) === currentUser.id;
    const otherUser = isBuyer ? conversation.seller_name : conversation.buyer_name;
    const otherUserId = isBuyer ? Number(conversation.seller_id) : Number(conversation.buyer_id);
    pageHeading.textContent = otherUser;
    pageBackButton.hidden = false;
    const closed = conversation.status !== "open";
    const ratingPanel = closed && isBuyer && conversation.completed_by !== null
      ? conversation.seller_rating === null
        ? `<form class="seller-rating-form" id="seller-rating-form" data-conversation-id="${selectedConversationId}"><fieldset><legend>${messageText("Beri rating untuk penjual", "Rate the seller")}</legend><div class="seller-rating-choices">${[1, 2, 3, 4, 5].map(rating => `<label><input type="radio" name="rating" value="${rating}" required><span aria-hidden="true">★</span><span class="sr-only">${rating} ${messageText("bintang", "stars")}</span></label>`).join("")}</div></fieldset><button type="submit">${messageText("Kirim rating", "Submit rating")}</button></form>`
        : `<p class="seller-rating-submitted" role="status">${messageText("Rating kamu:", "Your rating:")} ${"★".repeat(Number(conversation.seller_rating))}${"☆".repeat(5 - Number(conversation.seller_rating))}</p>`
      : "";
    const messageList = messages.length
      ? messages.map(message => renderMessage(message, selectedConversationId)).join("")
      : `<p class="chat-empty">${messageText("Belum ada pesan. Mulai obrolan dengan sopan, ya.", "No messages yet. Start a friendly conversation.")}</p>`;
    threadPanel.innerHTML = `<div class="thread-content"><div class="thread-header"><span class="seller-avatar">${escapeHtml(otherUser.charAt(0).toLocaleUpperCase("id"))}</span><div><h2>${escapeHtml(otherUser)}</h2><p>${messageText("Mahasiswa SecondSpace", "SecondSpace student")}</p></div><button class="thread-report-button" type="button" data-report-user aria-label="Laporkan akun" title="Laporkan akun">⚠</button></div><article class="thread-listing-card"><img src="api.php?resource=listing_image&amp;id=${Number(conversation.listing_id)}" alt="${escapeHtml(conversation.listing_name)}" loading="lazy"><div><span class="thread-listing-label">${messageText("BARANG YANG DITANYAKAN", "ITEM YOU ASKED ABOUT")}</span><strong>${escapeHtml(conversation.listing_name)}</strong><small>${money(Number(conversation.price))}</small></div><span class="thread-listing-arrow" aria-hidden="true">›</span></article><div class="message-list" id="message-list" aria-live="polite">${messageList}</div>${closed ? `<div class="chat-closed">Transaksi selesai. Chat ini sudah ditutup.</div>${ratingPanel}` : `<div class="chat-photo-preview" id="chat-photo-preview" hidden><img alt="Pratinjau foto yang akan dikirim"><button type="button" data-cancel-photo aria-label="Hapus foto">×</button></div><form class="chat-compose" id="chat-form" data-conversation-id="${selectedConversationId}"><label class="chat-image-picker" title="Kirim foto"><span aria-hidden="true">＋</span><input type="file" name="image" accept="image/jpeg,image/png,image/webp" aria-label="Pilih foto"></label><input name="message" maxlength="2000" placeholder="Tulis pesan..." autocomplete="off" aria-label="Tulis pesan"><button type="button" data-send-message aria-label="Kirim pesan">➤</button></form><button class="transaction-report-button" type="button" data-complete-conversation="${selectedConversationId}">Tandai transaksi selesai</button><p class="transaction-report-note">Saat salah satu pihak mengonfirmasi transaksi selesai, chat langsung ditutup.</p>`}<div class="report-modal-backdrop" id="report-modal-backdrop" hidden><section class="report-panel" id="report-panel" role="dialog" aria-modal="true" aria-labelledby="report-title"><button class="report-close-button" type="button" data-close-report aria-label="Tutup formulir laporan">×</button><h3 id="report-title">Laporkan ${escapeHtml(otherUser)}</h3><form id="report-form" data-conversation-id="${selectedConversationId}"><label>Alasan laporan<select name="reason" required><option value="other">Lainnya</option><option value="harassment">Pelecehan atau pesan tidak pantas</option><option value="fraud">Dugaan penipuan</option><option value="inappropriate_image">Foto tidak pantas</option></select></label><label>Ceritakan singkat<textarea name="details" maxlength="1000" required placeholder="Jelaskan apa yang perlu diperiksa admin..."></textarea></label><button type="submit">Kirim laporan</button></form></div></div>`;
    attachProfileAvatar(threadPanel.querySelector(".thread-header .seller-avatar"), otherUserId);
    localizeThreadUi();
    const composer = threadPanel.querySelector(".chat-compose");
    const completeButton = threadPanel.querySelector(".transaction-report-button");
    const transactionNote = threadPanel.querySelector(".transaction-report-note");
    if (composer && completeButton && transactionNote) {
      const footer = document.createElement("footer");
      footer.className = "thread-footer";
      const photoPreview = threadPanel.querySelector(".chat-photo-preview");
      const footerAnchor = photoPreview || composer;
      footerAnchor.parentNode.insertBefore(footer, footerAnchor);
      if (photoPreview) footer.append(photoPreview);
      footer.append(composer, completeButton, transactionNote);
    }
    layout.classList.toggle("transaction-closed", closed);
    layout.classList.add("has-selection");
    renderInbox();
    const messageListElement = threadPanel.querySelector("#message-list");
    if (messageListElement) {
      if (window.matchMedia("(max-width: 760px)").matches) {
        const lastMessage = messageListElement.lastElementChild;
        if (lastMessage) lastMessage.scrollIntoView({ block: "end" });
      } else {
        messageListElement.scrollTop = messageListElement.scrollHeight;
      }
    }
    const url = new URL(window.location.href);
    url.searchParams.set("conversation_id", String(selectedConversationId));
    window.history.replaceState({}, "", url);
  } catch (error) {
    showNotice(error instanceof Error ? error.message : messageText("Percakapan tidak dapat dimuat.", "Conversation could not be loaded."));
  }
}

async function sendChatMessage(form) {
  const input = form.elements.message;
  const photo = form.elements.image.files[0];
  const message = input.value.trim();
  if (!message && !photo) {
    showNotice(messageText("Tulis pesan atau pilih foto sebelum mengirim.", "Write a message or choose a photo before sending."));
    return;
  }
  const submit = form.querySelector("[data-send-message]");
  submit.disabled = true;
  try {
    const body = { body: message };
    if (photo) {
      if (photo.size > 2_000_000 || !["image/jpeg", "image/png", "image/webp"].includes(photo.type)) {
        throw new Error(messageText("Pilih foto JPEG, PNG, atau WebP maksimal 2 MB.", "Choose a JPEG, PNG, or WebP photo up to 2 MB."));
      }
      body.image = await imageFileToDataUrl(photo);
    }
    const conversationId = Number(form.dataset.conversationId);
    await requestApi("messages", {
      method: "POST",
      query: `&conversation_id=${conversationId}`,
      body
    });
    await openConversation(conversationId);
    loadConversations().catch(error => {
      showNotice(error instanceof Error
        ? `Pesan terkirim, tetapi daftar percakapan tidak dapat diperbarui: ${error.message}`
        : messageText("Pesan terkirim, tetapi daftar percakapan tidak dapat diperbarui.", "Message sent, but the conversation list could not be updated."));
    });
  } catch (error) {
    submit.disabled = false;
    showNotice(error instanceof Error ? error.message : messageText("Pesan tidak berhasil dikirim.", "Message could not be sent."));
  }
}

function imageFileToDataUrl(file) {
  return new Promise((resolve, reject) => {
    const reader = new FileReader();
    reader.addEventListener("load", () => typeof reader.result === "string"
      ? resolve(reader.result)
      : reject(new Error(messageText("Foto tidak dapat dibaca.", "The photo could not be read."))));
    reader.addEventListener("error", () => reject(new Error(messageText("Foto tidak dapat dibaca.", "The photo could not be read."))));
    reader.readAsDataURL(file);
  });
}

function showReportForm(messageId = "") {
  const backdrop = threadPanel.querySelector("#report-modal-backdrop");
  const panel = threadPanel.querySelector("#report-panel");
  const form = panel?.querySelector("#report-form");
  if (!backdrop || !panel || !form) return;
  form.dataset.messageId = messageId ? String(messageId) : "";
  form.elements.reason.querySelector('option[value="inappropriate_image"]').hidden = !messageId;
  form.elements.reason.value = messageId ? "inappropriate_image" : "other";
  backdrop.hidden = false;
  document.body.classList.add("report-modal-open");
  form.elements.details.focus();
}

function hideReportForm() {
  const backdrop = threadPanel.querySelector("#report-modal-backdrop");
  if (backdrop) backdrop.hidden = true;
  document.body.classList.remove("report-modal-open");
}

document.addEventListener("keydown", event => {
  if (event.key === "Escape") hideReportForm();
});

document.addEventListener("change", event => {
  if (event.target.matches('input[type="file"]')) {
    const preview = threadPanel.querySelector("#chat-photo-preview");
    const file = event.target.files[0];
    if (!preview || !file) return;
    if (file.size > 2_000_000 || !["image/jpeg", "image/png", "image/webp"].includes(file.type)) {
      showNotice(messageText("Pilih foto JPEG, PNG, atau WebP maksimal 2 MB.", "Choose a JPEG, PNG, or WebP photo up to 2 MB."));
      event.target.value = "";
      preview.hidden = true;
      return;
    }
    const image = preview.querySelector("img");
    image.src = URL.createObjectURL(file);
    preview.hidden = false;
  }
});

document.addEventListener("click", async event => {
  if (event.target.closest("#messages-back-button")) {
    selectedConversationId = null;
    emptyThread();
    renderInbox();
    const url = new URL(window.location.href);
    url.searchParams.delete("conversation_id");
    window.history.replaceState({}, "", url);
    return;
  }
  if (event.target.closest("[data-close-report]")) {
    hideReportForm();
    return;
  }
  if (event.target.id === "report-modal-backdrop") {
    hideReportForm();
    return;
  }
  const cancelPhoto = event.target.closest("[data-cancel-photo]");
  if (cancelPhoto) {
    const preview = threadPanel.querySelector("#chat-photo-preview");
    const input = threadPanel.querySelector('input[type="file"]');
    const image = preview?.querySelector("img");
    if (image?.src.startsWith("blob:")) URL.revokeObjectURL(image.src);
    if (input) input.value = "";
    if (preview) preview.hidden = true;
    return;
  }
  const conversationButton = event.target.closest("[data-conversation]");
  if (conversationButton) {
    await openConversation(Number(conversationButton.dataset.conversation));
    return;
  }
  const sendMessage = event.target.closest("[data-send-message]");
  if (sendMessage) {
    event.preventDefault();
    const form = sendMessage.closest("#chat-form");
    if (form) sendChatMessage(form);
    return;
  }
  if (event.target.closest("[data-back-inbox]")) {
    selectedConversationId = null;
    emptyThread();
    renderInbox();
    return;
  }
  if (event.target.closest("[data-report-user]")) {
    showReportForm();
    return;
  }
  const reportImage = event.target.closest("[data-report-message]");
  if (reportImage) {
    showReportForm(reportImage.dataset.reportMessage);
    return;
  }
  const completeButton = event.target.closest("[data-complete-conversation]");
  if (completeButton) {
    const confirmed = await window.showSecondSpaceConfirmation({
      title: messageText("Tandai transaksi selesai?", "Mark transaction complete?"),
      message: messageText(
        "Chat akan langsung ditutup untuk pembeli dan penjual.",
        "The chat will close for both the buyer and seller."
      ),
      cancelLabel: messageText("Batal", "Cancel"),
      confirmLabel: messageText("Tandai selesai", "Mark complete")
    });
    if (!confirmed) return;
    completeButton.disabled = true;
    try {
      await requestApi("conversations", {
        method: "POST",
        body: { action: "complete", conversation_id: Number(completeButton.dataset.completeConversation) }
      });
      await loadConversations();
      await openConversation(Number(completeButton.dataset.completeConversation));
      showNotice(messageText("Transaksi selesai dan chat sudah ditutup.", "Transaction complete and chat closed."), true);
    } catch (error) {
      completeButton.disabled = false;
      showNotice(error instanceof Error ? error.message : messageText("Transaksi tidak dapat diselesaikan.", "Transaction could not be completed."));
    }
  }
});

inboxSearch.addEventListener("input", renderInbox);

document.addEventListener("submit", async event => {
  if (event.target.id === "chat-form") {
    event.preventDefault();
    await sendChatMessage(event.target);
  } else if (event.target.id === "report-form") {
    event.preventDefault();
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
      const conversationId = Number(form.dataset.conversationId);
      hideReportForm();
      await openConversation(conversationId);
      showNotice(messageText("Laporan terkirim ke admin untuk ditinjau.", "Report sent to the admin for review."), true);
    } catch (error) {
      submit.disabled = false;
      showNotice(error instanceof Error ? error.message : messageText("Laporan tidak berhasil dikirim.", "Report could not be sent."));
    }
  } else if (event.target.id === "seller-rating-form") {
    event.preventDefault();
    const form = event.target;
    const submit = form.querySelector('[type="submit"]');
    const rating = Number(new FormData(form).get("rating"));
    if (!Number.isInteger(rating) || rating < 1 || rating > 5) {
      showNotice(messageText("Pilih rating dari 1 sampai 5.", "Choose a rating from 1 to 5."));
      return;
    }
    submit.disabled = true;
    try {
      await requestApi("conversations", {
        method: "POST",
        body: { action: "review", conversation_id: Number(form.dataset.conversationId), rating }
      });
      await loadConversations();
      await openConversation(Number(form.dataset.conversationId));
      showNotice(messageText("Rating penjual berhasil dikirim.", "Seller rating submitted."), true);
    } catch (error) {
      submit.disabled = false;
      showNotice(error instanceof Error ? error.message : messageText("Rating tidak dapat dikirim.", "Rating could not be submitted."));
    }
  }
});

loadConversations().then(() => {
  const conversationId = Number(new URLSearchParams(window.location.search).get("conversation_id"));
  if (Number.isSafeInteger(conversationId) && conversationId > 0 && conversations.some(conversation => Number(conversation.id) === conversationId)) {
    return openConversation(conversationId);
  }
  emptyThread();
}).catch(error => {
  inboxList.innerHTML = `<p class="chat-empty">${messageText("Percakapan tidak dapat dimuat.", "Conversations could not be loaded.")}</p>`;
  showNotice(error instanceof Error ? error.message : messageText("Daftar percakapan tidak dapat dimuat.", "The conversation list could not be loaded."));
});

document.addEventListener("secondspace:languagechange", event => {
  currentLanguage = event.detail?.language === "en" ? "en" : "id";
  if (!notice.hidden) {
    notice.textContent = currentLanguage === "en"
      ? (notificationTranslations[notice.dataset.message] || notice.dataset.message)
      : notice.dataset.message;
  }
  renderInbox();
  if (selectedConversationId !== null) openConversation(selectedConversationId, true);
  else emptyThread();
});
