(() => {
  const links = [...document.querySelectorAll('.profile-section-links a')];
  const mark = () => links.forEach(a => {
    if (a.hash === (location.hash || '#assign')) a.setAttribute('aria-current','location');
    else a.removeAttribute('aria-current');
  });
  window.addEventListener('hashchange', mark);
  mark();
})();
