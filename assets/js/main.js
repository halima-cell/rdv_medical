// ─────────────────────────────────────────────
//  assets/js/main.js — MediRDV
// ─────────────────────────────────────────────
document.addEventListener('DOMContentLoaded', () => {

  // 1. Navbar scroll shadow
  const navbar = document.querySelector('.navbar-main');
  if (navbar) {
    window.addEventListener('scroll', () => {
      navbar.classList.toggle('scrolled', window.scrollY > 8);
    }, { passive: true });
  }

  // 2. Sidebar mobile toggle
  const toggleBtn = document.getElementById('sidebar-toggle');
  const sidebar   = document.getElementById('sidebar');
  const overlay   = document.getElementById('sidebar-overlay');

  if (toggleBtn && sidebar) {
    toggleBtn.addEventListener('click', () => {
      const isOpen = sidebar.classList.toggle('open');
      if (overlay) overlay.style.display = isOpen ? 'block' : 'none';
    });
  }

  // 3. Auto-dismiss flash messages after 5s
  const flash = document.querySelector('.alert-flash');
  if (flash) {
    setTimeout(() => {
      flash.style.transition = 'opacity .4s';
      flash.style.opacity = '0';
      setTimeout(() => flash.remove(), 400);
    }, 5000);
  }

  // 4. Bootstrap tooltips
  if (typeof bootstrap !== 'undefined') {
    document.querySelectorAll('[data-bs-toggle="tooltip"]').forEach(el => {
      new bootstrap.Tooltip(el, { trigger: 'hover' });
    });
  }

  // 5. Live search (data-search-row / data-searchable)
  const searchInput = document.getElementById('live-search');
  if (searchInput) {
    searchInput.addEventListener('input', function () {
      const q = this.value.toLowerCase().trim();
      document.querySelectorAll('[data-search-row]').forEach(row => {
        const text = (row.querySelector('[data-searchable]')?.textContent ?? '').toLowerCase();
        row.style.display = q === '' || text.includes(q) ? '' : 'none';
      });
    });
  }

  // 6. Animated counters
  function animateCounter(el) {
    const target   = parseInt(el.dataset.target ?? el.textContent, 10) || 0;
    const duration = 1000;
    let start      = null;
    function step(ts) {
      if (!start) start = ts;
      const progress = Math.min((ts - start) / duration, 1);
      el.textContent = Math.floor(progress * target).toLocaleString('fr-FR');
      if (progress < 1) requestAnimationFrame(step);
    }
    requestAnimationFrame(step);
  }

  const counterObs = new IntersectionObserver(entries => {
    entries.forEach(e => {
      if (e.isIntersecting) { animateCounter(e.target); counterObs.unobserve(e.target); }
    });
  }, { threshold: 0.5 });
  document.querySelectorAll('[data-counter]').forEach(el => counterObs.observe(el));

  // 7. Animate on scroll
  const animObs = new IntersectionObserver(entries => {
    entries.forEach(e => {
      if (e.isIntersecting) {
        e.target.classList.add('animate-fade-in-up');
        animObs.unobserve(e.target);
      }
    });
  }, { threshold: 0.08 });
  document.querySelectorAll('[data-animate]').forEach(el => animObs.observe(el));

  // 8. Active sidebar link highlight
  const currentPath = window.location.pathname;
  document.querySelectorAll('.sidebar__link').forEach(a => {
    const href = (a.getAttribute('href') ?? '').replace('/rdv_medical', '');
    if (href && currentPath.includes(href) && href !== '/') {
      a.classList.add('active');
    }
  });

});
