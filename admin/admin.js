// Admin helpers: confirm before destructive buttons, close the mobile menu after navigating.
document.addEventListener("click", (e) => {
  const btn = e.target.closest("[data-confirm]");
  if (btn && !window.confirm(btn.dataset.confirm)) e.preventDefault();
});
document.querySelectorAll(".side nav a").forEach((a) =>
  a.addEventListener("click", () => { const t = document.getElementById("navtoggle"); if (t) t.checked = false; })
);
