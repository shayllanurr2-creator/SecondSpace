document.querySelectorAll("[data-password-toggle]").forEach(button => {
  button.addEventListener("click", () => {
    const input = document.getElementById(button.dataset.passwordToggle);
    if (!input) return;

    const showPassword = input.type === "password";
    input.type = showPassword ? "text" : "password";
    button.textContent = showPassword ? "Sembunyikan" : "Lihat";
    button.setAttribute("aria-label", `${showPassword ? "Sembunyikan" : "Tampilkan"} ${button.dataset.passwordLabel || "password"}`);
    button.setAttribute("aria-pressed", String(showPassword));
  });
});
