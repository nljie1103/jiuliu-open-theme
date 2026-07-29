(() => {
  'use strict';

  const q = (selector, root = document) => root.querySelector(selector);
  const qa = (selector, root = document) => [...root.querySelectorAll(selector)];

  const setScrolled = () => document.documentElement.classList.toggle('jl-page-scrolled', window.scrollY > 12);
  setScrolled();
  window.addEventListener('scroll', setScrolled, { passive: true });

  qa('[data-jl-ripple]').forEach((button) => {
    button.addEventListener('pointerdown', (event) => {
      const rect = button.getBoundingClientRect();
      const ripple = document.createElement('span');
      ripple.className = 'jl-ripple';
      ripple.style.left = `${event.clientX - rect.left}px`;
      ripple.style.top = `${event.clientY - rect.top}px`;
      button.appendChild(ripple);
      window.setTimeout(() => ripple.remove(), 650);
    });
  });

  qa('[data-jl-tabs]').forEach((tabs) => {
    const buttons = qa('[role="tab"]', tabs);
    buttons.forEach((button) => button.addEventListener('click', () => {
      buttons.forEach((item) => {
        const active = item === button;
        item.classList.toggle('is-active', active);
        item.setAttribute('aria-selected', active ? 'true' : 'false');
      });
    }));
  });

  qa('.jl-card, .jl-product, .jl-forum-row, .jl-dashboard-card').forEach((card) => {
    card.addEventListener('pointermove', (event) => {
      const rect = card.getBoundingClientRect();
      card.style.setProperty('--jl-pointer-x', `${event.clientX - rect.left}px`);
      card.style.setProperty('--jl-pointer-y', `${event.clientY - rect.top}px`);
    });
  });

  const nav = q('.jl-nav');
  const menuToggle = q('.jl-menu-toggle');
  const closeMobileNav = () => {
    nav?.classList.remove('is-open');
    menuToggle?.setAttribute('aria-expanded', 'false');
    document.documentElement.classList.remove('jl-nav-open');
  };
  menuToggle?.addEventListener('click', () => {
    requestAnimationFrame(() => {
      const open = nav?.classList.contains('is-open');
      document.documentElement.classList.toggle('jl-nav-open', Boolean(open));
    });
  });
  document.addEventListener('click', (event) => {
    if (!nav || !menuToggle || !nav.classList.contains('is-open')) return;
    if (!nav.contains(event.target) && !menuToggle.contains(event.target)) closeMobileNav();
  });
  document.addEventListener('keydown', (event) => {
    if (event.key === 'Escape') closeMobileNav();
  });

  const progress = q('[data-jl-reading-progress]');
  if (progress) {
    const updateProgress = () => {
      const article = q('.jl-article__content');
      if (!article) return;
      const rect = article.getBoundingClientRect();
      const total = Math.max(1, article.offsetHeight - window.innerHeight * 0.35);
      const read = Math.min(total, Math.max(0, -rect.top + window.innerHeight * 0.2));
      progress.style.transform = `scaleX(${read / total})`;
    };
    updateProgress();
    window.addEventListener('scroll', updateProgress, { passive: true });
    window.addEventListener('resize', updateProgress);
  }

  const copyButtons = qa('[data-jl-copy]');
  copyButtons.forEach((button) => button.addEventListener('click', async () => {
    const value = button.getAttribute('data-jl-copy') || '';
    try {
      await navigator.clipboard.writeText(value);
      const old = button.textContent;
      button.textContent = '已复制';
      window.setTimeout(() => { button.textContent = old; }, 1300);
    } catch (_) {}
  }));

  const reveal = new IntersectionObserver((entries) => {
    entries.forEach((entry) => {
      if (entry.isIntersecting) {
        entry.target.classList.add('is-visible');
        reveal.unobserve(entry.target);
      }
    });
  }, { threshold: 0.08, rootMargin: '0px 0px -30px' });
  qa('.jl-home-module, .jl-post-card, .jl-product, .jl-forum-row').forEach((item) => {
    item.classList.add('jl-ui-reveal');
    reveal.observe(item);
  });
})();
