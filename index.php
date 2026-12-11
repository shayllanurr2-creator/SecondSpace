<?php
declare(strict_types=1);

require_once __DIR__ . DIRECTORY_SEPARATOR . 'auth.php';
startUserSession();
$isAuthenticated = isUserAuthenticated();
header('Cache-Control: no-store');

$userCsrfToken = userCsrfToken();

$page = file_get_contents(__DIR__ . DIRECTORY_SEPARATOR . 'index.html');
if ($page === false) {
    throw new RuntimeException('Halaman utama tidak dapat dibaca.');
}

$csrfToken = htmlspecialchars($userCsrfToken, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$page = str_replace('__USER_CSRF_TOKEN__', $csrfToken, $page);
$page = str_replace('__USER_ID__', (string) ((int) ($_SESSION['user']['id'] ?? 0)), $page);
$page = str_replace('__USER_AUTHENTICATED__', $isAuthenticated ? 'true' : 'false', $page);

$requiredMarkerScript = <<<'HTML'
<script>
  (function () {
    function addRequiredMarkers() {
      document.querySelectorAll(
        "#sell-form .sell-form-field [required], #profile-edit-form .profile-form-field [required]"
      ).forEach(function (control) {
        var label = control.closest("label");
        if (!label) return;
        var title = label.querySelector(":scope > span");
        if (!title || title.querySelector(".required-mark")) return;
        var mark = document.createElement("span");
        mark.className = "required-mark";
        mark.setAttribute("aria-hidden", "true");
        mark.style.color = "#c0392b";
        mark.style.fontWeight = "700";
        mark.textContent = "*";
        title.appendChild(mark);
      });
    }

    addRequiredMarkers();
    new MutationObserver(addRequiredMarkers).observe(document.body, {
      childList: true,
      subtree: true
    });
  })();
</script>
HTML;

$page = str_replace("</body>", $requiredMarkerScript . "</body>", $page);
echo $page;