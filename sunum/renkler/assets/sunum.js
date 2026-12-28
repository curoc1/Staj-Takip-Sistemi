"use strict";
(() => {
  const names = {orijinal:"Orijinal", ...Object.fromEntries(Object.entries(window.STS_PALETTES).map(([id,p])=>[id,p.name]))};
  const original = {"1":"Lavanta yüzeyler, mor vurgu ve özgün mavi logo.","2":"Lavanta yüzeyler, mavi eylemler ve açık ana menü.","4":"Koyu lacivert ana menü, mavi eylemler ve yerel fontlar."};
  const read = () => {
    const query = new URLSearchParams(location.search);
    return {design:["1","2","4"].includes(query.get("tasarim")) ? query.get("tasarim") : "1", palette:Object.hasOwn(names,query.get("palet")) ? query.get("palet") : "orijinal"};
  };
  const render = ({design,palette}, updateURL = false) => {
    document.querySelector(`input[name="tasarim"][value="${design}"]`).checked = true;
    document.querySelector(`input[name="palet"][value="${palette}"]`).checked = true;
    const view = `onizlemeler/tasarim-${design}.html?palet=${palette}`;
    document.querySelector("#preview").src = view;
    document.querySelector("#direct-link").href = view;
    document.querySelector("#css-link").href = `paletler/tasarim-${design}/${palette}.css`;
    document.querySelector("#css-link").download = `sts-tasarim-${design}-${palette}.css`;
    const p = window.STS_PALETTES[palette];
    document.querySelector("#logo-sample").src = `assets/tasarim-${design}/sts-logo-icon.png`;
    // A stylesheet supplies the same filter as the implementable palette CSS.
    document.documentElement.dataset.palette = palette;
    document.querySelector("#palette-title").textContent = names[palette] + (p ? ` · ${p.accent}` : " · Kaynak renkler");
    document.querySelector("#palette-description").textContent = p ? p.subtitle + ". Logo aynı biçimde, palete uyumlu tonda." : original[design];
    document.querySelector("#preview-caption").textContent = `${design}. Tasarım / ${names[palette]}`;
    document.title = `STS · ${design}. Tasarım · ${names[palette]}`;
    if(updateURL) {
      const url = new URL(location.href);
      url.search = new URLSearchParams({tasarim:design,palet:palette}).toString();
      history.pushState(null,"",url);
    }
  };
  document.querySelectorAll(".controls input").forEach(input=>input.addEventListener("change",()=>render({design:document.querySelector('[name="tasarim"]:checked').value,palette:document.querySelector('[name="palet"]:checked').value},true)));
  window.addEventListener("popstate",()=>render(read()));
  render(read());
})();
