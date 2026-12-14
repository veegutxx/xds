/**
 * XDS Zimbabwe — Core UI, Theme, GSAP Directional Scroll, 3D Flip, Flatpickr & AJAX
 */
(function () {
  'use strict';

  const cfg = window.XDS_CONFIG || { basePath: '/', csrfToken: '' };
  const prefersReducedMotion = window.matchMedia('(prefers-reduced-motion: reduce)').matches;

  function apiUrl(endpoint) {
    return (cfg.basePath || '/').replace(/\/?$/, '/') + endpoint.replace(/^\/+/, '');
  }

  function refreshIcons() {
    if (window.lucide && typeof window.lucide.createIcons === 'function') {
      window.lucide.createIcons();
    }
  }

  // ---------------------------------------------------------------------------
  // 1. Light / Dark Theme Persistence
  // ---------------------------------------------------------------------------
  function getCurrentTheme() {
    return document.documentElement.getAttribute('data-theme') === 'dark' ? 'dark' : 'light';
  }

  function applyTheme(theme, persist) {
    const normalized = theme === 'dark' ? 'dark' : 'light';
    document.documentElement.setAttribute('data-theme', normalized);
    if (persist) {
      try {
        localStorage.setItem('xds-theme', normalized);
      } catch (err) {
        // Ignore storage errors in restricted browsing modes
      }
    }
    document.querySelectorAll('[data-theme-toggle]').forEach((btn) => {
      btn.setAttribute('aria-pressed', normalized === 'dark' ? 'true' : 'false');
      btn.setAttribute(
        'aria-label',
        normalized === 'dark' ? 'Switch to light mode' : 'Switch to dark mode'
      );
      const labelEl = btn.querySelector('[data-theme-label]');
      if (labelEl) {
        labelEl.textContent = normalized === 'dark' ? 'Light Mode' : 'Dark Mode';
      }
    });
    window.dispatchEvent(new CustomEvent('xds:themechange', { detail: { theme: normalized } }));
  }

  function initTheme() {
    applyTheme(getCurrentTheme(), false);
    document.querySelectorAll('[data-theme-toggle]').forEach((btn) => {
      btn.addEventListener('click', () => {
        applyTheme(getCurrentTheme() === 'dark' ? 'light' : 'dark', true);
      });
    });

    const media = window.matchMedia('(prefers-color-scheme: dark)');
    if (media && typeof media.addEventListener === 'function') {
      media.addEventListener('change', (ev) => {
        let saved = null;
        try {
          saved = localStorage.getItem('xds-theme');
        } catch (err) {}
        if (!saved) {
          applyTheme(ev.matches ? 'dark' : 'light', false);
        }
      });
    }
  }

  // ---------------------------------------------------------------------------
  // 2. Sticky Header, Dropdowns, User Avatar Portal & Mobile Drawer
  // ---------------------------------------------------------------------------
  function initNavigation() {
    const header = document.querySelector('.site-header');
    if (header) {
      const onScroll = () => {
        header.classList.toggle('is-scrolled', window.scrollY > 12);
      };
      onScroll();
      window.addEventListener('scroll', onScroll, { passive: true });
    }

    // Desktop click-toggled dropdowns & User Avatar popover
    const avatarWrap = document.querySelector('[data-avatar-portal]');
    const avatarBtn = document.querySelector('[data-avatar-trigger]');

    if (avatarWrap && avatarBtn) {
      avatarBtn.addEventListener('click', (e) => {
        e.stopPropagation();
        const open = !avatarWrap.classList.contains('is-open');
        avatarWrap.classList.toggle('is-open', open);
        avatarBtn.setAttribute('aria-expanded', open ? 'true' : 'false');
      });
    }

    document.querySelectorAll('[data-nav-dropdown-btn]').forEach((btn) => {
      const item = btn.closest('.nav-item');
      if (!item) return;

      // Treat clicking a dropdown nav item just like hovering (never sticks on mouseleave)
      btn.addEventListener('click', (e) => {
        e.preventDefault();
        e.stopPropagation();
        document.querySelectorAll('.nav-item.is-open').forEach((other) => {
          if (other !== item) {
            other.classList.remove('is-open');
            const ob = other.querySelector('[data-nav-dropdown-btn]');
            if (ob) ob.setAttribute('aria-expanded', 'false');
          }
        });
        item.classList.add('is-open');
        btn.setAttribute('aria-expanded', 'true');
      });

      item.addEventListener('mouseenter', () => {
        document.querySelectorAll('.nav-item.is-open').forEach((other) => {
          if (other !== item) {
            other.classList.remove('is-open');
            const ob = other.querySelector('[data-nav-dropdown-btn]');
            if (ob) ob.setAttribute('aria-expanded', 'false');
          }
        });
        item.classList.add('is-open');
        btn.setAttribute('aria-expanded', 'true');
      });

      item.addEventListener('mouseleave', () => {
        item.classList.remove('is-open');
        btn.setAttribute('aria-expanded', 'false');
        if (document.activeElement === btn) {
          btn.blur();
        }
      });
    });

    document.addEventListener('click', (e) => {
      if (avatarWrap && !avatarWrap.contains(e.target)) {
        avatarWrap.classList.remove('is-open');
        if (avatarBtn) avatarBtn.setAttribute('aria-expanded', 'false');
      }
      document.querySelectorAll('.nav-item.is-open').forEach((item) => {
        if (!item.contains(e.target)) {
          item.classList.remove('is-open');
          const b = item.querySelector('[data-nav-dropdown-btn]');
          if (b) b.setAttribute('aria-expanded', 'false');
        }
      });
    });

    // Mobile Drawer
    const drawer = document.getElementById('mobile-drawer');
    const backdrop = document.getElementById('mobile-drawer-backdrop');
    const openBtns = document.querySelectorAll('[data-drawer-open]');
    const closeBtns = document.querySelectorAll('[data-drawer-close]');

    function setDrawer(open) {
      if (!drawer || !backdrop) return;
      drawer.classList.toggle('is-open', open);
      backdrop.classList.toggle('is-open', open);
      drawer.setAttribute('aria-hidden', open ? 'false' : 'true');
      openBtns.forEach((b) => b.setAttribute('aria-expanded', open ? 'true' : 'false'));
      document.body.style.overflow = open ? 'hidden' : '';
    }

    openBtns.forEach((btn) => btn.addEventListener('click', () => setDrawer(true)));
    closeBtns.forEach((btn) => btn.addEventListener('click', () => setDrawer(false)));
    if (backdrop) backdrop.addEventListener('click', () => setDrawer(false));

    // Mobile accordions
    document.querySelectorAll('[data-mobile-accordion-trigger]').forEach((trigger) => {
      trigger.addEventListener('click', () => {
        const container = trigger.closest('.mobile-accordion');
        const expanded = !container.classList.contains('is-open');
        container.classList.toggle('is-open', expanded);
        trigger.setAttribute('aria-expanded', expanded ? 'true' : 'false');
      });
    });

    document.addEventListener('keydown', (e) => {
      if (e.key === 'Escape') {
        setDrawer(false);
        if (avatarWrap) {
          avatarWrap.classList.remove('is-open');
          if (avatarBtn) avatarBtn.setAttribute('aria-expanded', 'false');
        }
        closeAllModals();
      }
    });
  }

  // ---------------------------------------------------------------------------
  // 3. GSAP + ScrollTrigger Scroll Entrance Cards
  //    Scroll down -> animate IN once and stay visible
  // ---------------------------------------------------------------------------
  function initScrollAnimations() {
    if (prefersReducedMotion || !window.gsap || !window.ScrollTrigger) {
      return;
    }

    window.gsap.registerPlugin(window.ScrollTrigger);

    const cards = window.gsap.utils.toArray('.xds-scroll-card');
    cards.forEach((card, index) => {
      const delay = (index % 4) * 0.06;
      window.gsap.fromTo(
        card,
        {
          autoAlpha: 0,
          y: 32,
          scale: 0.97,
        },
        {
          autoAlpha: 1,
          y: 0,
          scale: 1,
          duration: 0.6,
          delay: delay,
          ease: 'power3.out',
          clearProps: 'transform',
          scrollTrigger: {
            trigger: card,
            start: 'top 90%',
            once: true,
            toggleActions: 'play none none none',
          },
        }
      );
    });
  }

  // ---------------------------------------------------------------------------
  // 4. 3D Flip Cards (Keyboard & Touch Accessibility)
  // ---------------------------------------------------------------------------
  function initFlipCards() {
    document.querySelectorAll('.xds-flip-card').forEach((card) => {
      card.addEventListener('click', (e) => {
        if (e.target.closest('a, button')) return;
        card.classList.toggle('is-flipped');
      });
      card.addEventListener('keydown', (e) => {
        if (e.key === 'Enter' || e.key === ' ') {
          if (e.target.closest('a, button')) return;
          e.preventDefault();
          card.classList.toggle('is-flipped');
        }
      });
    });
  }

  // ---------------------------------------------------------------------------
  // 5. Modals (Portal, Credit Sign-up / Report Request, Article Reader)
  // ---------------------------------------------------------------------------
  function openModal(id) {
    const modal = document.getElementById(id);
    if (!modal) return;
    modal.classList.add('is-open');
    modal.setAttribute('aria-hidden', 'false');
    document.body.style.overflow = 'hidden';
    const focusable = modal.querySelector('input, select, textarea, button, a[href]');
    if (focusable) {
      setTimeout(() => focusable.focus(), 60);
    }
  }

  function closeModal(modal) {
    if (!modal) return;
    modal.classList.remove('is-open');
    modal.setAttribute('aria-hidden', 'true');
    document.body.style.overflow = '';
  }

  function closeAllModals() {
    document.querySelectorAll('.xds-modal.is-open').forEach(closeModal);
  }

  function initModals() {
    document.querySelectorAll('[data-modal-open]').forEach((trigger) => {
      trigger.addEventListener('click', (e) => {
        e.preventDefault();
        const targetId = trigger.getAttribute('data-modal-open');
        // Close mobile drawer if open
        const drawer = document.getElementById('mobile-drawer');
        if (drawer && drawer.classList.contains('is-open')) {
          drawer.classList.remove('is-open');
          const bd = document.getElementById('mobile-drawer-backdrop');
          if (bd) bd.classList.remove('is-open');
        }
        openModal(targetId);
      });
    });

    document.querySelectorAll('[data-modal-close]').forEach((btn) => {
      btn.addEventListener('click', () => {
        closeModal(btn.closest('.xds-modal'));
      });
    });

    document.querySelectorAll('.xds-modal').forEach((modal) => {
      modal.addEventListener('click', (e) => {
        if (e.target === modal) {
          closeModal(modal);
        }
      });
    });
  }

  // ---------------------------------------------------------------------------
  // 6. Flatpickr Date & Business Hours Time Picker
  // ---------------------------------------------------------------------------
  function initFlatpickr() {
    if (typeof window.flatpickr !== 'function') return;

    document.querySelectorAll('[data-flatpickr-date]').forEach((input) => {
      window.flatpickr(input, {
        dateFormat: 'Y-m-d',
        altInput: true,
        altFormat: 'D, d M Y',
        minDate: 'today',
        disableMobile: false,
        disable: [
          function (date) {
            return date.getDay() === 0 || date.getDay() === 6; // Closed Sat & Sun
          },
        ],
      });
    });

    document.querySelectorAll('[data-flatpickr-time]').forEach((input) => {
      window.flatpickr(input, {
        enableTime: true,
        noCalendar: true,
        dateFormat: 'H:i',
        time_24hr: true,
        minTime: '08:00',
        maxTime: '16:30',
        minuteIncrement: 15,
        disableMobile: false,
      });
    });
  }

  // ---------------------------------------------------------------------------
  // 7. AJAX Forms (Contact & Quick Credit Service Modals -> inc/contact/index.php)
  // ---------------------------------------------------------------------------
  function initAjaxForms() {
    document.querySelectorAll('[data-ajax-contact-form]').forEach((form) => {
      form.addEventListener('submit', async (e) => {
        e.preventDefault();

        const alertBox = form.querySelector('[data-form-alert]');
        const submitBtn = form.querySelector('button[type="submit"]');
        const originalBtnHtml = submitBtn ? submitBtn.innerHTML : '';

        // Clear prior field errors
        form.querySelectorAll('.field-error').forEach((el) => (el.textContent = ''));
        form.querySelectorAll('.is-invalid').forEach((el) => el.classList.remove('is-invalid'));
        if (alertBox) {
          alertBox.className = 'form-alert';
          alertBox.textContent = '';
        }

        const formData = new FormData(form);
        const payload = {};
        formData.forEach((val, key) => {
          payload[key] = val;
        });
        if (!payload.csrf_token) {
          payload.csrf_token = cfg.csrfToken || '';
        }

        if (submitBtn) {
          submitBtn.disabled = true;
          submitBtn.innerHTML = '<span>Sending...</span>';
        }

        try {
          const response = await fetch(apiUrl('inc/contact/index.php'), {
            method: 'POST',
            headers: {
              'Content-Type': 'application/json',
              'X-CSRF-Token': payload.csrf_token,
              Accept: 'application/json',
            },
            body: JSON.stringify(payload),
          });

          const data = await response.json();

          if (!response.ok || !data.ok) {
            if (data.errors && typeof data.errors === 'object') {
              Object.entries(data.errors).forEach(([field, msg]) => {
                const input = form.querySelector(`[name="${field}"]`);
                if (input) input.classList.add('is-invalid');
                const errEl = form.querySelector(`[data-error-for="${field}"]`);
                if (errEl) errEl.textContent = msg;
              });
            }
            if (alertBox) {
              alertBox.className = 'form-alert is-visible is-error';
              alertBox.textContent = data.message || 'Please check the form fields and try again.';
            }
          } else {
            if (alertBox) {
              alertBox.className = 'form-alert is-visible is-success';
              alertBox.textContent = data.message || 'Thank you! Your enquiry has been received.';
            }
            form.reset();
            // Clear flatpickr alt inputs if any
            form.querySelectorAll('[data-flatpickr-date], [data-flatpickr-time]').forEach((el) => {
              if (el._flatpickr) el._flatpickr.clear();
            });
          }
        } catch (err) {
          if (alertBox) {
            alertBox.className = 'form-alert is-visible is-error';
            alertBox.textContent =
              'Network error while submitting your enquiry. Please try again or call +263 242 779 344.';
          }
        } finally {
          if (submitBtn) {
            submitBtn.disabled = false;
            submitBtn.innerHTML = originalBtnHtml;
            refreshIcons();
          }
        }
      });
    });
  }

  // ---------------------------------------------------------------------------
  // 8. Articles Live AJAX Search & Category Filter (opens common view page)
  // ---------------------------------------------------------------------------
  function initArticlesModule() {
    const grid = document.getElementById('articles-grid');
    if (!grid) return;

    const searchInput = document.getElementById('articles-search');
    const pills = document.querySelectorAll('[data-article-category]');
    const countLabel = document.getElementById('articles-count');

    let currentCategory = 'all';
    let currentQuery = '';
    let debounceTimer = null;

    function escapeHtml(str) {
      return String(str || '')
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;');
    }

    async function fetchArticles() {
      grid.setAttribute('aria-busy', 'true');
      const params = new URLSearchParams();
      if (currentCategory && currentCategory !== 'all') params.set('category', currentCategory);
      if (currentQuery.trim() !== '') params.set('q', currentQuery.trim());
      params.set('per_page', '12');

      try {
        const res = await fetch(apiUrl('inc/articles/index.php?' + params.toString()), {
          headers: { Accept: 'application/json' },
        });
        const data = await res.json();
        if (!data.ok) return;

        if (countLabel) {
          countLabel.textContent = `${data.total} article${data.total === 1 ? '' : 's'} found`;
        }

        if (!data.items.length) {
          grid.innerHTML =
            '<div class="glass-card" style="padding:36px;text-align:center;grid-column:1/-1;"><h3>No matching articles</h3><p style="margin-bottom:0;">Try clearing your search or selecting a different category.</p></div>';
          return;
        }

        grid.innerHTML = data.items
          .map(
            (art) => `
          <article class="glass-card glass-card-hover article-card">
            <div class="article-card-body">
              <div class="article-meta">
                <span class="category-badge">${escapeHtml(art.category)}</span>
                <span>${escapeHtml(art.formatted_date)}</span>
                <span>&bull; ${escapeHtml(art.read_time_minutes)} min read</span>
              </div>
              <div class="article-card-top">
                <a href="${escapeHtml(art.url)}" style="flex-shrink:0;">
                  <img class="article-thumb" src="${escapeHtml(art.image_url)}" alt="${escapeHtml(art.title)}" loading="lazy">
                </a>
                <div>
                  <h3><a href="${escapeHtml(art.url)}">${escapeHtml(art.title)}</a></h3>
                  <p style="margin-bottom:0;font-size:0.92rem;">${escapeHtml(art.summary)}</p>
                </div>
              </div>
              <div class="article-card-footer">
                <span style="font-size:0.82rem;color:var(--text-muted);">${escapeHtml(art.author)}</span>
                <div style="display:flex;align-items:center;gap:8px;">
                  <button type="button" class="btn btn-glass btn-sm" data-quick-share data-share-title="${escapeHtml(art.title)}" data-share-text="${escapeHtml(art.summary)}" data-share-url="${escapeHtml(art.canonical_url || art.url)}" aria-label="Share ${escapeHtml(art.title)}" title="Share article">
                    <i data-lucide="share-2"></i>
                  </button>
                  <a href="${escapeHtml(art.url)}" class="btn btn-primary btn-sm">
                    <span>Read More</span>
                    <i data-lucide="arrow-right"></i>
                  </a>
                </div>
              </div>
            </div>
          </article>`
          )
          .join('');
        refreshIcons();
      } catch (err) {
        // Keep existing server-rendered content on transient network failure
      } finally {
        grid.setAttribute('aria-busy', 'false');
      }
    }

    pills.forEach((pill) => {
      pill.addEventListener('click', () => {
        pills.forEach((p) => p.classList.remove('is-active'));
        pill.classList.add('is-active');
        currentCategory = pill.getAttribute('data-article-category') || 'all';
        fetchArticles();
      });
    });

    if (searchInput) {
      searchInput.addEventListener('input', () => {
        currentQuery = searchInput.value;
        clearTimeout(debounceTimer);
        debounceTimer = setTimeout(fetchArticles, 260);
      });
    }
  }

  // ---------------------------------------------------------------------------
  // 8b. Hero Business Insights Text Carousel
  // ---------------------------------------------------------------------------
  function initHeroCarousel() {
    const root = document.querySelector('[data-hero-carousel]');
    if (!root) return;

    const slides = Array.from(root.querySelectorAll('[data-hero-slide]'));
    const dots = Array.from(root.querySelectorAll('[data-carousel-dot]'));
    const prevBtn = root.querySelector('[data-carousel-prev]');
    const nextBtn = root.querySelector('[data-carousel-next]');

    if (slides.length <= 1) return;

    let current = 0;
    let timer = null;

    function goTo(index) {
      const nextIndex = (index + slides.length) % slides.length;
      if (nextIndex === current) return;

      slides[current].classList.remove('is-active');
      slides[current].setAttribute('aria-hidden', 'true');
      if (dots[current]) {
        dots[current].classList.remove('is-active');
        dots[current].setAttribute('aria-selected', 'false');
      }

      current = nextIndex;
      slides[current].classList.add('is-active');
      slides[current].setAttribute('aria-hidden', 'false');
      if (dots[current]) {
        dots[current].classList.add('is-active');
        dots[current].setAttribute('aria-selected', 'true');
      }
    }

    function stopAuto() {
      if (timer) {
        clearInterval(timer);
        timer = null;
      }
    }

    function startAuto() {
      if (prefersReducedMotion) return;
      stopAuto();
      timer = setInterval(() => goTo(current + 1), 6500);
    }

    if (prevBtn) {
      prevBtn.addEventListener('click', () => {
        goTo(current - 1);
        startAuto();
      });
    }

    if (nextBtn) {
      nextBtn.addEventListener('click', () => {
        goTo(current + 1);
        startAuto();
      });
    }

    dots.forEach((dot) => {
      dot.addEventListener('click', () => {
        const idx = parseInt(dot.getAttribute('data-carousel-dot') || '0', 10);
        goTo(idx);
        startAuto();
      });
    });

    root.addEventListener('mouseenter', stopAuto);
    root.addEventListener('mouseleave', startAuto);
    root.addEventListener('focusin', stopAuto);
    root.addEventListener('focusout', startAuto);

    document.addEventListener('visibilitychange', () => {
      if (document.hidden) {
        stopAuto();
      } else {
        startAuto();
      }
    });

    startAuto();
  }

  // ---------------------------------------------------------------------------
  // 8c. Article Sharing (Native Web Share API + Copy Link & Social Popover)
  // ---------------------------------------------------------------------------
  function initArticleShare() {
    async function copyText(url, btn) {
      try {
        if (navigator.clipboard && navigator.clipboard.writeText) {
          await navigator.clipboard.writeText(url);
        } else {
          const ta = document.createElement('textarea');
          ta.value = url;
          document.body.appendChild(ta);
          ta.select();
          document.execCommand('copy');
          ta.remove();
        }
        const span = btn.querySelector('span');
        if (span) {
          const orig = span.textContent;
          span.textContent = 'Link Copied!';
          setTimeout(() => { span.textContent = orig; }, 2200);
        }
      } catch (err) {}
    }

    document.addEventListener('click', async (e) => {
      // Popover share button
      const shareBtn = e.target.closest('[data-share-btn]');
      if (shareBtn) {
        e.preventDefault();
        e.stopPropagation();
        const wrap = shareBtn.closest('[data-share-wrap]');
        const title = shareBtn.getAttribute('data-share-title') || document.title;
        const text = shareBtn.getAttribute('data-share-text') || '';
        const url = shareBtn.getAttribute('data-share-url') || window.location.href;

        // Use native Web Share sheet on touch/mobile devices when supported
        if (navigator.share && window.matchMedia('(pointer: coarse)').matches) {
          try {
            await navigator.share({ title, text, url });
            return;
          } catch (err) {}
        }

        const open = !wrap.classList.contains('is-open');
        document.querySelectorAll('[data-share-wrap].is-open').forEach((w) => w.classList.remove('is-open'));
        wrap.classList.toggle('is-open', open);
        shareBtn.setAttribute('aria-expanded', open ? 'true' : 'false');
        return;
      }

      // Copy link inside popover
      const copyBtn = e.target.closest('[data-share-copy]');
      if (copyBtn) {
        e.preventDefault();
        await copyText(copyBtn.getAttribute('data-share-copy') || window.location.href, copyBtn);
        return;
      }

      // Quick share buttons on cards & article footer
      const quickBtn = e.target.closest('[data-quick-share]');
      if (quickBtn) {
        e.preventDefault();
        const title = quickBtn.getAttribute('data-share-title') || document.title;
        const text = quickBtn.getAttribute('data-share-text') || '';
        const url = quickBtn.getAttribute('data-share-url') || window.location.href;
        if (navigator.share) {
          try {
            await navigator.share({ title, text, url });
            return;
          } catch (err) {}
        }
        await copyText(url, quickBtn);
        return;
      }

      // Close open share popovers when clicking outside
      if (!e.target.closest('[data-share-wrap]')) {
        document.querySelectorAll('[data-share-wrap].is-open').forEach((w) => {
          w.classList.remove('is-open');
          const b = w.querySelector('[data-share-btn]');
          if (b) b.setAttribute('aria-expanded', 'false');
        });
      }
    });
  }

  // ---------------------------------------------------------------------------
  // 9. FAQ Live AJAX Filtering & Smooth Accordion
  // ---------------------------------------------------------------------------
  function initFaqModule() {
    const list = document.getElementById('faq-list');
    if (!list) return;

    const searchInput = document.getElementById('faq-search');
    const pills = document.querySelectorAll('[data-faq-category]');
    const countLabel = document.getElementById('faq-count');
    let currentCategory = 'all';
    let currentQuery = '';
    let debounceTimer = null;

    function escapeHtml(str) {
      return String(str || '')
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;');
    }

    function toggleFaqItem(item) {
      const panel = item.querySelector('.faq-panel');
      const trigger = item.querySelector('.faq-trigger');
      const isOpen = item.classList.contains('is-open');

      // Collapse siblings for clean reading
      list.querySelectorAll('.faq-item.is-open').forEach((other) => {
        if (other !== item) {
          other.classList.remove('is-open');
          const op = other.querySelector('.faq-panel');
          const ot = other.querySelector('.faq-trigger');
          if (op) op.style.maxHeight = '0px';
          if (ot) ot.setAttribute('aria-expanded', 'false');
        }
      });

      if (isOpen) {
        item.classList.remove('is-open');
        if (panel) panel.style.maxHeight = '0px';
        if (trigger) trigger.setAttribute('aria-expanded', 'false');
      } else {
        item.classList.add('is-open');
        if (panel) panel.style.maxHeight = panel.scrollHeight + 'px';
        if (trigger) trigger.setAttribute('aria-expanded', 'true');
      }
    }

    list.addEventListener('click', (e) => {
      const trigger = e.target.closest('.faq-trigger');
      if (!trigger) return;
      toggleFaqItem(trigger.closest('.faq-item'));
    });

    async function fetchFaqs() {
      list.setAttribute('aria-busy', 'true');
      const params = new URLSearchParams();
      if (currentCategory && currentCategory !== 'all') params.set('category', currentCategory);
      if (currentQuery.trim() !== '') params.set('q', currentQuery.trim());

      try {
        const res = await fetch(apiUrl('inc/faqs/index.php?' + params.toString()), {
          headers: { Accept: 'application/json' },
        });
        const data = await res.json();
        if (!data.ok) return;

        if (countLabel) {
          countLabel.textContent = `${data.total} question${data.total === 1 ? '' : 's'}`;
        }

        if (!data.items.length) {
          list.innerHTML =
            '<div class="glass-card" style="padding:32px;text-align:center;"><h3>No matching questions found</h3><p style="margin-bottom:0;">Try a different keyword or contact our Harare team directly.</p></div>';
          return;
        }

        list.innerHTML = data.items
          .map(
            (faq, idx) => `
          <div class="glass-card faq-item${idx === 0 ? ' is-open' : ''}">
            <button type="button" class="faq-trigger" aria-expanded="${idx === 0 ? 'true' : 'false'}">
              <span class="faq-trigger-left">
                <span class="faq-icon-badge"><i data-lucide="${escapeHtml(faq.icon_key || 'help-circle')}"></i></span>
                <span>${escapeHtml(faq.question)}</span>
              </span>
              <i data-lucide="chevron-down" class="faq-chevron"></i>
            </button>
            <div class="faq-panel" style="${idx === 0 ? 'max-height:480px;' : ''}">
              <div class="faq-panel-inner">
                <p style="margin-bottom:10px;">${escapeHtml(faq.answer)}</p>
                <span class="category-badge">${escapeHtml(faq.category)}</span>
              </div>
            </div>
          </div>`
          )
          .join('');
        refreshIcons();
      } catch (err) {
        // Keep SSR content on network error
      } finally {
        list.setAttribute('aria-busy', 'false');
      }
    }

    pills.forEach((pill) => {
      pill.addEventListener('click', () => {
        pills.forEach((p) => p.classList.remove('is-active'));
        pill.classList.add('is-active');
        currentCategory = pill.getAttribute('data-faq-category') || 'all';
        fetchFaqs();
      });
    });

    if (searchInput) {
      searchInput.addEventListener('input', () => {
        currentQuery = searchInput.value;
        clearTimeout(debounceTimer);
        debounceTimer = setTimeout(fetchFaqs, 240);
      });
    }
  }

  // ---------------------------------------------------------------------------
  // 10. Paynow Public Checkout Modal & Express Mobile Polling
  // ---------------------------------------------------------------------------
  function initPaynowCheckout() {
    const form = document.querySelector('[data-paynow-checkout-form]');
    if (!form) return;

    let services = [];
    try {
      services = JSON.parse(form.getAttribute('data-services') || '[]');
    } catch (e) {}

    const currencyInput = form.querySelector('[data-pn-currency-input]');
    const currencyBtns = form.querySelectorAll('[data-pn-currency-btn]');
    const svcSelect = form.querySelector('[data-pn-service-select]');
    const qtyInput = form.querySelector('[data-pn-qty-input]');
    const descEl = form.querySelector('[data-pn-service-desc]');
    const totalEl = form.querySelector('[data-pn-total-display]');
    const channelSelect = form.querySelector('[data-pn-channel-select]');
    const mobileWrap = form.querySelector('[data-pn-mobile-wrap]');
    const alertBox = form.querySelector('[data-pn-alert]');
    const submitBtn = form.querySelector('[data-pn-submit]');
    const formBody = form.querySelector('[data-pn-form-body]');
    const expressStage = form.querySelector('[data-pn-express-stage]');
    let pollTimer = null;

    function escHtml(str) {
      return String(str || '')
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;');
    }

    function formatMoney(cur, amount) {
      return `${cur} ${Number(amount || 0).toLocaleString('en-US', {
        minimumFractionDigits: 2,
        maximumFractionDigits: 2,
      })}`;
    }

    function updatePricing() {
      const cur = (currencyInput && currencyInput.value) || 'USD';
      const selectedId = Number((svcSelect && svcSelect.value) || 0);
      const qty = Math.max(1, Math.min(20, Number((qtyInput && qtyInput.value) || 1)));

      if (svcSelect) {
        Array.from(svcSelect.options).forEach((opt) => {
          const item = services.find((s) => Number(s.id) === Number(opt.value));
          if (item) {
            const p = cur === 'USD' ? item.price_usd : item.price_zig;
            opt.textContent = `${item.title} — ${formatMoney(cur, p)}`;
          }
        });
      }

      const active = services.find((s) => Number(s.id) === selectedId) || services[0];
      if (active) {
        const unit = cur === 'USD' ? active.price_usd : active.price_zig;
        if (descEl) descEl.textContent = active.description || '';
        if (totalEl) totalEl.textContent = formatMoney(cur, unit * qty);
      }
    }

    currencyBtns.forEach((btn) => {
      btn.addEventListener('click', () => {
        const cur = btn.getAttribute('data-pn-currency-btn') || 'USD';
        if (currencyInput) currencyInput.value = cur;
        currencyBtns.forEach((other) => {
          const active = other === btn;
          other.classList.toggle('is-active', active);
          other.setAttribute('aria-pressed', active ? 'true' : 'false');
        });
        updatePricing();
      });
    });

    if (svcSelect) svcSelect.addEventListener('change', updatePricing);
    if (qtyInput) qtyInput.addEventListener('input', updatePricing);
    if (channelSelect && mobileWrap) {
      channelSelect.addEventListener('change', () => {
        mobileWrap.style.display = channelSelect.value === 'web' ? 'none' : '';
      });
    }
    updatePricing();

    form.addEventListener('submit', async (e) => {
      e.preventDefault();
      if (pollTimer) {
        clearInterval(pollTimer);
        pollTimer = null;
      }

      form.querySelectorAll('[data-pn-error]').forEach((el) => (el.textContent = ''));
      form.querySelectorAll('.is-invalid').forEach((el) => el.classList.remove('is-invalid'));
      if (alertBox) {
        alertBox.className = 'form-alert';
        alertBox.textContent = '';
      }

      const payload = {};
      new FormData(form).forEach((val, key) => {
        payload[key] = val;
      });
      if (!payload.csrf_token) payload.csrf_token = cfg.csrfToken || '';

      const origHtml = submitBtn ? submitBtn.innerHTML : '';
      if (submitBtn) {
        submitBtn.disabled = true;
        submitBtn.innerHTML = '<span>Connecting to Paynow...</span>';
      }

      try {
        const res = await fetch(apiUrl('inc/paynow/initiate.php'), {
          method: 'POST',
          headers: {
            'Content-Type': 'application/json',
            'X-CSRF-Token': payload.csrf_token,
            Accept: 'application/json',
          },
          body: JSON.stringify(payload),
        });
        const data = await res.json();

        if (!res.ok || !data.ok) {
          if (data.errors && typeof data.errors === 'object') {
            Object.entries(data.errors).forEach(([field, msg]) => {
              const inp = form.querySelector(`[name="${field}"]`);
              if (inp) inp.classList.add('is-invalid');
              const errEl = form.querySelector(`[data-pn-error="${field}"]`);
              if (errEl) errEl.textContent = msg;
            });
          }
          if (alertBox) {
            alertBox.className = 'form-alert is-visible is-error';
            alertBox.textContent = data.message || 'Could not initialize Paynow payment.';
          }
          if (submitBtn) {
            submitBtn.disabled = false;
            submitBtn.innerHTML = origHtml;
            refreshIcons();
          }
          return;
        }

        if (data.channel === 'web' && data.browser_url) {
          if (alertBox) {
            alertBox.className = 'form-alert is-visible is-success';
            alertBox.textContent = data.message || 'Redirecting to Paynow...';
          }
          window.location.href = data.browser_url;
          return;
        }

        // Express Mobile Checkout (EcoCash, OneMoney, InnBucks)
        if (formBody) formBody.style.display = 'none';
        if (expressStage) {
          expressStage.style.display = 'block';
          const innbucksHtml = data.innbucks_code
            ? `<div class="paynow-innbucks-box">
                 <span style="font-size:0.78rem;color:var(--text-muted);display:block;">InnBucks Authorization Code</span>
                 <strong class="paynow-innbucks-code">${escHtml(data.innbucks_code)}</strong>
                 ${data.innbucks_expiry ? `<span style="font-size:0.78rem;color:var(--text-muted);display:block;margin-bottom:8px;">Expires: ${escHtml(data.innbucks_expiry)}</span>` : ''}
                 <button type="button" class="btn btn-glass btn-sm" data-copy-ib="${escHtml(data.innbucks_code)}">
                   <i data-lucide="copy"></i><span>Copy Code</span>
                 </button>
               </div>`
            : '';

          expressStage.innerHTML = `
            <div style="display:flex;align-items:center;gap:12px;margin-bottom:10px;">
              <span class="paynow-status-orb is-pending" style="width:42px;height:42px;"><i data-lucide="loader-2" class="paynow-spin"></i></span>
              <div>
                <strong style="display:block;color:var(--heading-color);">Awaiting Mobile Confirmation</strong>
                <span style="font-size:0.84rem;color:var(--text-muted);">Order: ${escHtml(data.order_reference)} &bull; ${escHtml(data.currency)} ${escHtml(data.total_amount)}</span>
              </div>
            </div>
            <p style="font-size:0.9rem;margin-bottom:12px;">${escHtml(data.instructions || 'Check your phone to enter your mobile wallet PIN. This screen updates automatically once Paynow confirms payment.')}</p>
            ${innbucksHtml}
            <div style="display:flex;gap:10px;flex-wrap:wrap;margin-top:14px;">
              <a href="${escHtml(data.return_url)}" class="btn btn-primary btn-sm">Open Full Status Page</a>
              <button type="button" class="btn btn-glass btn-sm" data-pn-back-form>Start New Payment</button>
            </div>
          `;
          refreshIcons();

          const copyBtn = expressStage.querySelector('[data-copy-ib]');
          if (copyBtn) {
            copyBtn.addEventListener('click', async () => {
              const code = copyBtn.getAttribute('data-copy-ib') || '';
              try {
                if (navigator.clipboard) await navigator.clipboard.writeText(code);
                const sp = copyBtn.querySelector('span');
                if (sp) {
                  sp.textContent = 'Copied!';
                  setTimeout(() => (sp.textContent = 'Copy Code'), 2000);
                }
              } catch (err) {}
            });
          }

          const backBtn = expressStage.querySelector('[data-pn-back-form]');
          if (backBtn) {
            backBtn.addEventListener('click', () => {
              if (pollTimer) clearInterval(pollTimer);
              expressStage.style.display = 'none';
              if (formBody) formBody.style.display = '';
              if (submitBtn) {
                submitBtn.disabled = false;
                submitBtn.innerHTML = origHtml;
                refreshIcons();
              }
            });
          }

          let attempts = 0;
          pollTimer = setInterval(async () => {
            attempts++;
            if (attempts > 24) {
              clearInterval(pollTimer);
              return;
            }
            try {
              const sr = await fetch(data.status_url, { headers: { Accept: 'application/json' } });
              const sd = await sr.json();
              if (sd.ok && (sd.is_paid || sd.is_failed)) {
                clearInterval(pollTimer);
                window.location.href = data.return_url;
              }
            } catch (err) {}
          }, 4000);
        }
      } catch (err) {
        if (alertBox) {
          alertBox.className = 'form-alert is-visible is-error';
          alertBox.textContent = 'Network error while connecting to Paynow. Please try again.';
        }
        if (submitBtn) {
          submitBtn.disabled = false;
          submitBtn.innerHTML = origHtml;
          refreshIcons();
        }
      }
    });
  }

  // ---------------------------------------------------------------------------
  // 11. Paynow Return Landing & Live Receipt Poller (/payment/return/)
  // ---------------------------------------------------------------------------
  function initPaymentReturnPage() {
    const root = document.getElementById('xds-payment-return-root');
    if (!root) return;

    const statusUrl = root.getAttribute('data-status-url');
    const orb = document.getElementById('pr-status-orb');
    const pill = document.getElementById('pr-status-pill');
    const title = document.getElementById('pr-status-title');
    const desc = document.getElementById('pr-status-desc');
    const expressBox = document.getElementById('pr-express-box');
    const receiptBody = document.getElementById('pr-receipt-body');
    const metaGrid = document.getElementById('pr-meta-grid');
    const itemsBox = document.getElementById('pr-items-box');
    const recheckBtn = document.getElementById('pr-recheck-btn');
    const printBtn = document.getElementById('pr-print-btn');

    let timer = null;
    let pollCount = 0;

    function escHtml(str) {
      return String(str || '')
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;');
    }

    function renderReceipt(data) {
      if (data.is_paid) {
        orb.className = 'paynow-status-orb is-paid';
        orb.innerHTML = '<i data-lucide="check-circle-2"></i>';
        pill.textContent = 'Payment Confirmed';
        title.textContent = 'Thank You — Your Payment Is Confirmed';
        desc.textContent =
          'Our Harare bureau team has received your paid order and queued it for immediate review.';
        if (printBtn) printBtn.style.display = 'inline-flex';
        if (recheckBtn) recheckBtn.style.display = 'none';
        if (expressBox) expressBox.style.display = 'none';
      } else if (data.is_failed) {
        orb.className = 'paynow-status-orb is-failed';
        orb.innerHTML = '<i data-lucide="x-circle"></i>';
        pill.textContent = data.tx_status || 'Cancelled';
        title.textContent = 'Payment Was Not Completed';
        desc.textContent =
          'Paynow reported this transaction as cancelled or unsuccessful. No charge was finalized.';
        if (expressBox) expressBox.style.display = 'none';
      } else {
        orb.className = 'paynow-status-orb is-pending';
        orb.innerHTML = '<i data-lucide="loader-2" class="paynow-spin"></i>';
        pill.textContent = data.tx_status || 'Pending Confirmation';
        title.textContent = 'Awaiting Paynow Settlement';
        desc.textContent =
          'If you just completed payment, confirmation typically arrives within a few seconds.';

        if (expressBox && (data.innbucks_code || data.instructions || data.browser_url)) {
          expressBox.style.display = 'block';
          expressBox.innerHTML = `
            ${data.instructions ? `<p style="margin:0 0 10px;font-size:0.9rem;">${escHtml(data.instructions)}</p>` : ''}
            ${data.innbucks_code ? `<div class="paynow-innbucks-box"><span style="font-size:0.78rem;color:var(--text-muted);display:block;">InnBucks Authorization Code</span><strong class="paynow-innbucks-code">${escHtml(data.innbucks_code)}</strong>${data.innbucks_expiry ? `<span style="font-size:0.76rem;color:var(--text-muted);">Expires: ${escHtml(data.innbucks_expiry)}</span>` : ''}</div>` : ''}
            ${data.browser_url ? `<a href="${escHtml(data.browser_url)}" class="btn btn-lime btn-sm" style="margin-top:8px;">Resume Paynow Checkout</a>` : ''}
          `;
        }
      }

      if (receiptBody && metaGrid && itemsBox) {
        receiptBody.style.display = 'block';
        metaGrid.innerHTML = `
          <div class="paynow-meta-item"><span>Order Reference</span><strong>${escHtml(data.order_reference)}</strong></div>
          <div class="paynow-meta-item"><span>Paynow Reference</span><strong>${escHtml(data.paynow_reference || 'Pending')}</strong></div>
          <div class="paynow-meta-item"><span>Amount</span><strong>${escHtml(data.currency)} ${escHtml(data.total_amount)}</strong></div>
          <div class="paynow-meta-item"><span>Channel / Status</span><strong>${escHtml(String(data.channel || 'web').toUpperCase())} &bull; ${escHtml(data.status)}</strong></div>
        `;

        const rows = (data.items || [])
          .map(
            (it) => `
          <div class="paynow-item-row">
            <div>
              <strong>${escHtml(it.title)}</strong>
              <span style="display:block;font-size:0.78rem;color:var(--text-muted);">${escHtml(it.service_code)} &times; ${escHtml(it.quantity)}</span>
            </div>
            <strong>${escHtml(data.currency)} ${escHtml(it.line_total)}</strong>
          </div>`
          )
          .join('');
        itemsBox.innerHTML = `<div class="paynow-items-title">Ordered Bureau Services</div>${rows}`;
      }

      refreshIcons();
    }

    async function checkStatus() {
      try {
        const res = await fetch(statusUrl, { headers: { Accept: 'application/json' } });
        const data = await res.json();
        if (!res.ok || !data.ok) {
          orb.className = 'paynow-status-orb is-failed';
          orb.innerHTML = '<i data-lucide="alert-triangle"></i>';
          pill.textContent = 'Unavailable';
          title.textContent = 'Could Not Load Receipt';
          desc.textContent = data.message || 'Invalid or unauthorized order receipt link.';
          if (timer) clearInterval(timer);
          refreshIcons();
          return;
        }

        renderReceipt(data);
        if (data.is_paid || data.is_failed) {
          if (timer) clearInterval(timer);
        }
      } catch (err) {
        // Retry silently on transient network error
      }
    }

    if (recheckBtn) {
      recheckBtn.addEventListener('click', () => {
        checkStatus();
      });
    }

    checkStatus();
    timer = setInterval(() => {
      pollCount++;
      if (pollCount >= 24) {
        clearInterval(timer);
        return;
      }
      checkStatus();
    }, 4000);
  }

  // ---------------------------------------------------------------------------
  // Bootstrap on DOMContentLoaded
  // ---------------------------------------------------------------------------
  document.addEventListener('DOMContentLoaded', () => {
    refreshIcons();
    initTheme();
    initNavigation();
    initFlipCards();
    initModals();
    initFlatpickr();
    initAjaxForms();
    initArticlesModule();
    initArticleShare();
    initHeroCarousel();
    initFaqModule();
    initPaynowCheckout();
    initPaymentReturnPage();
    initScrollAnimations();
  });
})();
