window.showSecondSpaceConfirmation = function ({ title, message, cancelLabel, confirmLabel }) {
  const dialog = document.createElement("dialog");
  dialog.className = "transaction-confirmation";
  dialog.setAttribute("aria-labelledby", "transaction-confirmation-title");
  dialog.setAttribute("aria-describedby", "transaction-confirmation-message");
  dialog.innerHTML = `
    <div class="transaction-confirmation__content">
      <h2 id="transaction-confirmation-title"></h2>
      <p id="transaction-confirmation-message"></p>
      <div class="transaction-confirmation__actions">
        <button class="transaction-confirmation__cancel" type="button"></button>
        <button class="transaction-confirmation__accept" type="button"></button>
      </div>
    </div>
  `;
  dialog.querySelector("#transaction-confirmation-title").textContent = title;
  dialog.querySelector("#transaction-confirmation-message").textContent = message;

  const cancelButton = dialog.querySelector(".transaction-confirmation__cancel");
  const acceptButton = dialog.querySelector(".transaction-confirmation__accept");
  cancelButton.textContent = cancelLabel;
  acceptButton.textContent = confirmLabel;

  return new Promise(resolve => {
    dialog.addEventListener("close", () => {
      const confirmed = dialog.returnValue === "confirm";
      dialog.remove();
      resolve(confirmed);
    }, { once: true });
    cancelButton.addEventListener("click", () => dialog.close("cancel"));
    acceptButton.addEventListener("click", () => dialog.close("confirm"));
    document.body.append(dialog);
    dialog.showModal();
    cancelButton.focus();
  });
};
