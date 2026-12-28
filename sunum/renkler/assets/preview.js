"use strict";
(() => {
  const names = {orijinal:"Orijinal",grafit:"Grafit",orman:"Orman",murdum:"Mürdüm",bakir:"Bakır"};
  const query = new URLSearchParams(location.search);
  const requested = query.get("palet");
  const palette = Object.hasOwn(names, requested) ? requested : "orijinal";
  const design = document.documentElement.dataset.design;
  document.querySelector("#palette-css").href = `../paletler/tasarim-${design}/${palette}.css`;
  document.documentElement.dataset.palette = palette;
  document.querySelector("#palette-name").textContent = names[palette];
  document.title = `STS · ${design}. Tasarım · ${names[palette]}`;
  const status = document.querySelector("#demo-status");
  const dialog = document.querySelector("#ornek-form");
  let opener = null;
  document.querySelectorAll("[data-demo]").forEach(link => link.addEventListener("click", event => {
    event.preventDefault();
    status.textContent = `${link.dataset.demo}: çevrimdışı renk örneği. Gerçek işlem yapılmadı.`;
    status.scrollIntoView({block:"nearest"});
  }));
  document.querySelectorAll("[data-open-create]").forEach(button => button.addEventListener("click", () => {
    opener = button;
    document.querySelector("#form-title").textContent = button.classList.contains("btn--edit") ? "Örnek alanı düzenle" : "Örnek alan ekle";
    dialog.showModal();
  }));
  document.querySelector("[data-close-create]").addEventListener("click", () => dialog.close());
  dialog.addEventListener("close", () => opener?.focus());
  dialog.querySelector("form").addEventListener("submit", event => {
    event.preventDefault();
    status.textContent = "Önizleme tamamlandı. Girilen örnek veri kaydedilmedi; sunucu bağlantısı yapılmadı.";
    dialog.close();
  });
  document.querySelectorAll(".tree-branch__toggle").forEach(button => button.addEventListener("click", () => {
    const expanded = button.getAttribute("aria-expanded") === "true";
    button.setAttribute("aria-expanded", String(!expanded));
    document.getElementById(button.getAttribute("aria-controls")).hidden = expanded;
  }));
  const toggles = [...document.querySelectorAll(".sidebar-toggle")];
  const closeNav = () => {
    document.querySelectorAll(".sidebar-open").forEach(panel => panel.classList.remove("sidebar-open"));
    toggles.forEach(button => button.setAttribute("aria-expanded", "false"));
  };
  toggles.forEach(button => button.addEventListener("click", () => {
    const expanded = button.getAttribute("aria-expanded") === "true";
    closeNav();
    if (!expanded) {
      document.getElementById(button.getAttribute("aria-controls")).classList.add("sidebar-open");
      button.setAttribute("aria-expanded", "true");
    }
  }));
  document.querySelectorAll("[data-close-nav]").forEach(button => button.addEventListener("click", closeNav));
  document.addEventListener("keydown", event => { if (event.key === "Escape") closeNav(); });
})();
