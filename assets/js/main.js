'use strict';
(() => {
  const doc = document;
  const root = doc.documentElement;
  const darkKey = window.JLTheme?.darkStorageKey || 'jl-theme-dark';
  const saved = localStorage.getItem(darkKey);
  if (saved === '1') root.classList.add('jl-dark');

  doc.querySelector('[data-jl-dark]')?.addEventListener('click', () => {
    root.classList.toggle('jl-dark');
    localStorage.setItem(darkKey, root.classList.contains('jl-dark') ? '1' : '0');
  });

  const searchPanel = doc.querySelector('.jl-search-panel');
  doc.querySelector('[data-jl-search]')?.addEventListener('click', () => {
    if (!searchPanel) return;
    searchPanel.hidden = !searchPanel.hidden;
    if (!searchPanel.hidden) searchPanel.querySelector('input')?.focus();
  });

  const menuButton = doc.querySelector('.jl-menu-toggle');
  const nav = doc.querySelector('.jl-nav');
  menuButton?.addEventListener('click', () => {
    const open = nav?.classList.toggle('is-open') || false;
    menuButton.setAttribute('aria-expanded', open ? 'true' : 'false');
  });

  const slider = doc.querySelector('[data-jl-slider]');
  if (slider) {
    const slides = [...slider.querySelectorAll('.jl-hero__slide')];
    const dots = [...slider.querySelectorAll('.jl-hero__dots button')];
    let index = 0;
    let timer = null;
    const show = (next) => {
      index = (next + slides.length) % slides.length;
      slides.forEach((el, i) => el.classList.toggle('is-active', i === index));
      dots.forEach((el, i) => el.classList.toggle('is-active', i === index));
    };
    const start = () => {
      if (slides.length < 2) return;
      clearInterval(timer);
      timer = setInterval(() => show(index + 1), Number(window.JLTheme?.sliderInterval || 6000));
    };
    dots.forEach((dot, i) => dot.addEventListener('click', () => { show(i); start(); }));
    slider.addEventListener('mouseenter', () => clearInterval(timer));
    slider.addEventListener('mouseleave', start);
    start();
  }
})();
