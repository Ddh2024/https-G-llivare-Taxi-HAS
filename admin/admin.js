// Admin behaviour: confirm destructive actions, mobile menu. No inline scripts (strict CSP).
(() => {
  "use strict";

  document.addEventListener("click", (e) => {
    const btn = e.target.closest("[data-confirm]");
    if (btn && !window.confirm(btn.dataset.confirm)) e.preventDefault();
  });

  const menuBtn = document.querySelector(".menubtn");
  const side = document.getElementById("sidenav");
  if (!menuBtn || !side) return;

  const setOpen = (open) => {
    menuBtn.setAttribute("aria-expanded", String(open));
    document.body.classList.toggle("nav-open", open);
    if (open) requestAnimationFrame(() => side.querySelector("nav a")?.focus());
  };
  menuBtn.addEventListener("click", () => setOpen(menuBtn.getAttribute("aria-expanded") !== "true"));
  document.addEventListener("keydown", (e) => {
    if (e.key === "Escape" && document.body.classList.contains("nav-open")) { setOpen(false); menuBtn.focus(); }
  });
  document.addEventListener("click", (e) => {
    if (document.body.classList.contains("nav-open") && !side.contains(e.target) && !menuBtn.contains(e.target)) setOpen(false);
  });
})();
