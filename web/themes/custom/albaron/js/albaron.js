/**
 * Al-Baron theme behaviours.
 */
((Drupal, once) => {
  'use strict';

  /** Collect a navigable image group from a clicked thumbnail. */
  const buildGroup = (clickedImg) => {
    const ctx =
      clickedImg.closest('.product-gallery') ||
      clickedImg.closest('.masonry') ||
      clickedImg.closest('[data-lightbox]');
    let imgs;
    if (ctx && ctx.classList.contains('product-gallery')) {
      const thumbs = ctx.querySelectorAll('.product-gallery__thumbs img');
      imgs = thumbs.length ? [...thumbs] : [clickedImg];
    } else if (ctx) {
      imgs = [...ctx.querySelectorAll('img')];
    } else {
      imgs = [clickedImg];
    }
    const seen = new Set();
    const group = [];
    imgs.forEach((im) => {
      const large = im.getAttribute('data-large') || im.currentSrc || im.src;
      if (seen.has(large)) {
        return;
      }
      seen.add(large);
      const figCap = im.closest('figure') ? im.closest('figure').querySelector('figcaption') : null;
      const caption =
        im.getAttribute('data-caption') || (figCap ? figCap.textContent.trim() : '') || im.alt || '';
      group.push({ large, alt: im.alt || '', caption });
    });
    const clickedLarge = clickedImg.getAttribute('data-large') || clickedImg.currentSrc || clickedImg.src;
    let index = group.findIndex((g) => g.large === clickedLarge);
    if (index < 0) {
      index = 0;
    }
    return { group, index };
  };

  /** Create (once) the shared gallery lightbox and return it. */
  const ensureLightbox = () => {
    let box = document.querySelector('.lightbox');
    if (box) {
      return box;
    }
    box = document.createElement('div');
    box.className = 'lightbox';
    box.innerHTML =
      '<button class="lightbox__close" aria-label="Close">&times;</button>' +
      '<button class="lightbox__nav lightbox__prev" aria-label="Previous image">&#8249;</button>' +
      '<figure class="lightbox__stage"><img class="lightbox__img" alt=""><figcaption class="lightbox__caption"></figcaption></figure>' +
      '<button class="lightbox__nav lightbox__next" aria-label="Next image">&#8250;</button>' +
      '<div class="lightbox__counter"></div>';
    document.body.appendChild(box);

    const state = { group: [], index: 0 };
    const imgEl = box.querySelector('.lightbox__img');
    const capEl = box.querySelector('.lightbox__caption');
    const countEl = box.querySelector('.lightbox__counter');
    const prevBtn = box.querySelector('.lightbox__prev');
    const nextBtn = box.querySelector('.lightbox__next');
    const reduced = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
    let animating = false;

    const setImage = (item, index) => {
      imgEl.src = item.large;
      imgEl.alt = item.alt;
      capEl.textContent = item.caption || '';
      const multi = state.group.length > 1;
      countEl.textContent = multi ? `${index + 1} / ${state.group.length}` : '';
      prevBtn.hidden = !multi;
      nextBtn.hidden = !multi;
    };

    // Fade + slide + zoom the image in from the given x offset.
    const enter = (fromX) => {
      if (reduced) {
        imgEl.style.opacity = '1';
        imgEl.style.transform = 'none';
        return;
      }
      imgEl.style.transition = 'none';
      imgEl.style.opacity = '0';
      imgEl.style.transform = `translateX(${fromX}px) scale(0.96)`;
      void imgEl.offsetWidth;
      imgEl.style.transition = 'opacity 0.3s ease, transform 0.45s cubic-bezier(0.22, 1, 0.36, 1)';
      imgEl.style.opacity = '1';
      imgEl.style.transform = 'translateX(0) scale(1)';
    };

    const animateTo = (d) => {
      const n = state.group.length;
      if (n < 2 || animating) {
        return;
      }
      const nextIndex = (state.index + d + n) % n;
      const item = state.group[nextIndex];
      if (reduced) {
        state.index = nextIndex;
        setImage(item, nextIndex);
        return;
      }
      animating = true;
      const preload = new Image();
      const proceed = () => {
        // Exit current image towards the opposite side.
        imgEl.style.transition = 'opacity 0.2s ease, transform 0.25s ease';
        imgEl.style.opacity = '0';
        imgEl.style.transform = `translateX(${-d * 48}px) scale(0.97)`;
        window.setTimeout(() => {
          state.index = nextIndex;
          setImage(item, nextIndex);
          enter(d * 48);
          window.setTimeout(() => { animating = false; }, 420);
        }, 180);
      };
      preload.onload = proceed;
      preload.onerror = proceed;
      preload.src = item.large;
    };

    const close = () => {
      box.classList.remove('is-open');
      document.body.style.overflow = '';
    };

    box._open = ({ group, index }) => {
      state.group = group;
      state.index = index;
      setImage(group[index], index);
      box.classList.add('is-open');
      document.body.style.overflow = 'hidden';
      enter(0);
    };

    box.querySelector('.lightbox__close').addEventListener('click', close);
    prevBtn.addEventListener('click', (e) => { e.stopPropagation(); animateTo(-1); });
    nextBtn.addEventListener('click', (e) => { e.stopPropagation(); animateTo(1); });
    box.addEventListener('click', (e) => {
      if (e.target === box || e.target.classList.contains('lightbox__stage')) {
        close();
      }
    });
    document.addEventListener('keydown', (e) => {
      if (!box.classList.contains('is-open')) {
        return;
      }
      if (e.key === 'Escape') {
        close();
      } else if (e.key === 'ArrowLeft') {
        animateTo(-1);
      } else if (e.key === 'ArrowRight') {
        animateTo(1);
      }
    });
    return box;
  };

  /** Sticky header state on scroll. */
  Drupal.behaviors.albaronHeader = {
    attach(context) {
      once('albaron-header', '.site-header', context).forEach((header) => {
        const onScroll = () => {
          header.classList.toggle('is-scrolled', window.scrollY > 24);
        };
        onScroll();
        window.addEventListener('scroll', onScroll, { passive: true });
      });
    },
  };

  /** Mobile navigation toggle. */
  Drupal.behaviors.albaronNav = {
    attach(context) {
      once('albaron-nav', '.nav-toggle', context).forEach((toggle) => {
        const nav = document.querySelector('.primary-nav');
        const backdrop = document.querySelector('.nav-backdrop');
        if (!nav) {
          return;
        }
        const compact = window.matchMedia('(max-width: 1200px)');
        const setState = (open) => {
          toggle.classList.toggle('is-open', open);
          nav.classList.toggle('is-open', open);
          nav.inert = compact.matches && !open;
          toggle.setAttribute('aria-expanded', String(open));
          if (backdrop) {
            backdrop.classList.toggle('is-visible', open);
          }
          document.body.style.overflow = open ? 'hidden' : '';
        };
        toggle.addEventListener('click', () => setState(!nav.classList.contains('is-open')));
        if (backdrop) {
          backdrop.addEventListener('click', () => setState(false));
        }
        nav.querySelectorAll('a').forEach((link) =>
          link.addEventListener('click', () => setState(false)),
        );
        document.addEventListener('keydown', (event) => {
          if (!nav.classList.contains('is-open')) {
            return;
          }
          if (event.key === 'Escape') {
            setState(false);
            toggle.focus();
          }
          if (event.key === 'Tab') {
            const first = nav.querySelector('a[href]');
            const last = [...nav.querySelectorAll('a[href]')].pop();
            if (document.activeElement === toggle) {
              event.preventDefault();
              (event.shiftKey ? last : first)?.focus();
            } else if ((!event.shiftKey && document.activeElement === last) || (event.shiftKey && document.activeElement === first)) {
              event.preventDefault();
              toggle.focus();
            }
          }
        });
        if (compact.addEventListener) {
          compact.addEventListener('change', () => setState(false));
        } else {
          compact.addListener(() => setState(false));
        }
        setState(false);
      });
    },
  };

  /** Main menu dropdowns (click/keyboard; hover is handled in CSS). */
  Drupal.behaviors.albaronNavDropdown = {
    attach(context) {
      const toggles = once('albaron-nav-dropdown', '.site-header .primary-nav__toggle', context);
      if (!toggles.length) {
        return;
      }
      const desktop = window.matchMedia('(min-width: 1201px)');
      const setOpen = (toggle, open) => toggle.setAttribute('aria-expanded', String(open));
      const closeAll = (except) =>
        document.querySelectorAll('.site-header .primary-nav__toggle').forEach((t) => {
          if (t !== except) {
            setOpen(t, false);
          }
        });

      toggles.forEach((toggle) => {
        const item = toggle.closest('.primary-nav__item--parent');
        toggle.addEventListener('click', () => {
          const open = toggle.getAttribute('aria-expanded') !== 'true';
          closeAll(toggle);
          setOpen(toggle, open);
        });
        item.addEventListener('mouseleave', () => {
          if (desktop.matches) {
            setOpen(toggle, false);
          }
        });
        item.addEventListener('keydown', (event) => {
          if (event.key === 'Escape' && toggle.getAttribute('aria-expanded') === 'true') {
            event.stopPropagation();
            setOpen(toggle, false);
            toggle.focus();
          }
        });
        item.addEventListener('focusout', (event) => {
          if (desktop.matches && !item.contains(event.relatedTarget)) {
            setOpen(toggle, false);
          }
        });
      });

      document.addEventListener('click', (event) => {
        if (!event.target.closest('.primary-nav__item--parent')) {
          closeAll();
        }
      });
    },
  };

  Drupal.behaviors.albaronHeroGallery = {
    attach(context) {
      once('albaron-hero', '[data-hero-gallery]', context).forEach((hero) => {
        const slides = [...hero.querySelectorAll('.hero__slide')];
        const controls = hero.querySelector('.hero__controls');
        const pause = hero.querySelector('[data-hero-pause]');
        const counter = hero.querySelector('.hero__counter');
        const reducedMotion = window.matchMedia('(prefers-reduced-motion: reduce)');
        let index = 0;
        let playing = !reducedMotion.matches;
        let visible = true;
        let timer;
        let request = 0;

        const show = async (direction) => {
          const next = (index + direction + slides.length) % slides.length;
          const currentRequest = ++request;
          try {
            await slides[next].decode();
          } catch {
            return;
          }
          if (currentRequest !== request || !hero.isConnected) {
            return;
          }
          slides.forEach((slide) => slide.classList.remove('is-leaving'));
          slides[index].classList.remove('is-active');
          slides[index].classList.add('is-leaving');
          index = next;
          slides[index].classList.add('is-active');
          counter.textContent = `${String(index + 1).padStart(2, '0')} / ${String(slides.length).padStart(2, '0')}`;
        };

        const sync = () => {
          window.clearInterval(timer);
          const running = playing && visible && !document.hidden;
          hero.classList.toggle('hero--playing', running);
          pause.setAttribute('aria-label', playing ? pause.dataset.pauseLabel : pause.dataset.playLabel);
          pause.title = pause.getAttribute('aria-label');
          pause.firstElementChild.innerHTML = playing ? '&#10074;&#10074;' : '&#9654;';
          if (running) {
            timer = window.setInterval(() => {
              if (!hero.isConnected) {
                window.clearInterval(timer);
                return;
              }
              show(1);
            }, 7000);
          }
        };

        hero.querySelector('[data-hero-prev]').addEventListener('click', () => {
          playing = false;
          sync();
          show(-1);
        });
        hero.querySelector('[data-hero-next]').addEventListener('click', () => {
          playing = false;
          sync();
          show(1);
        });
        pause.addEventListener('click', () => {
          playing = !playing;
          sync();
        });
        document.addEventListener('visibilitychange', sync);
        const motionChanged = () => {
          playing = !reducedMotion.matches;
          sync();
        };
        if (reducedMotion.addEventListener) {
          reducedMotion.addEventListener('change', motionChanged);
        } else {
          reducedMotion.addListener(motionChanged);
        }
        if ('IntersectionObserver' in window) {
          new IntersectionObserver((entries) => {
            visible = entries[0].isIntersecting;
            sync();
          }).observe(hero);
        }
        controls.hidden = false;
        sync();
      });
    },
  };

  /** Product detail: swap main gallery image from thumbnails. */
  Drupal.behaviors.albaronProductGallery = {
    attach(context) {
      once('albaron-pgallery', '.product-gallery', context).forEach((gallery) => {
        const main = gallery.querySelector('.product-gallery__main img');
        if (!main) {
          return;
        }
        gallery.querySelectorAll('.product-gallery__thumbs img').forEach((thumb) => {
          thumb.addEventListener('click', () => {
            const next = thumb.getAttribute('data-large') || thumb.src;
            main.src = next;
          });
        });
      });
    },
  };

  /** Gallery lightbox with prev/next navigation, counter and captions. */
  Drupal.behaviors.albaronLightbox = {
    attach(context) {
      const triggers = once(
        'albaron-lightbox',
        '.masonry__item img, .product-gallery__main img, [data-lightbox] img',
        context,
      );
      if (!triggers.length) {
        return;
      }
      const box = ensureLightbox();
      triggers.forEach((img) => {
        img.style.cursor = 'zoom-in';
        img.addEventListener('click', () => box._open(buildGroup(img)));
      });
    },
  };

  /** Certificate frames: 3D tilt + light reflection; open with keyboard. */
  Drupal.behaviors.albaronCertificates = {
    attach(context) {
      const frames = once('albaron-cert', '.cert__frame', context);
      if (!frames.length) {
        return;
      }
      const reduced = window.matchMedia('(prefers-reduced-motion: reduce)');
      const finePointer = window.matchMedia('(hover: hover) and (pointer: fine)');
      frames.forEach((frame) => {
        const img = frame.querySelector('img');
        // Clicks on the image itself are handled by the lightbox behaviour.
        frame.addEventListener('click', (event) => {
          if (img && event.target !== img) {
            img.click();
          }
        });
        frame.addEventListener('pointermove', (event) => {
          if (reduced.matches || !finePointer.matches) {
            return;
          }
          const rect = frame.getBoundingClientRect();
          const x = (event.clientX - rect.left) / rect.width;
          const y = (event.clientY - rect.top) / rect.height;
          frame.style.setProperty('--ry', `${(x - 0.5) * 14}deg`);
          frame.style.setProperty('--rx', `${(0.5 - y) * 12}deg`);
          frame.style.setProperty('--mx', `${x * 100}%`);
          frame.style.setProperty('--my', `${y * 100}%`);
        });
        frame.addEventListener('pointerleave', () => {
          ['--rx', '--ry', '--mx', '--my'].forEach((prop) => frame.style.removeProperty(prop));
        });
      });
    },
  };

  /** Animated count-up for the stat numbers when they scroll into view. */
  Drupal.behaviors.albaronCounters = {
    attach(context) {
      const counters = once('albaron-counter', '.stat__num', context);
      if (!counters.length) {
        return;
      }
      const reduced = window.matchMedia('(prefers-reduced-motion: reduce)').matches;

      const run = (el) => {
        const match = String(el.textContent).trim().match(/^(\D*)([\d.,]+)(\D*)$/);
        if (!match) {
          return;
        }
        const [, prefix, rawNum, suffix] = match;
        const target = parseFloat(rawNum.replace(/,/g, ''));
        if (Number.isNaN(target)) {
          return;
        }
        if (reduced) {
          el.textContent = `${prefix}${target}${suffix}`;
          return;
        }
        const duration = 1600;
        const start = performance.now();
        const tick = (now) => {
          const p = Math.min((now - start) / duration, 1);
          const eased = 1 - Math.pow(1 - p, 3);
          const value = Math.round(target * eased);
          el.textContent = `${prefix}${value}${suffix}`;
          if (p < 1) {
            requestAnimationFrame(tick);
          }
        };
        requestAnimationFrame(tick);
      };

      if (!('IntersectionObserver' in window)) {
        counters.forEach(run);
        return;
      }
      const observer = new IntersectionObserver((entries, obs) => {
        entries.forEach((entry) => {
          if (entry.isIntersecting) {
            run(entry.target);
            obs.unobserve(entry.target);
          }
        });
      }, { threshold: 0.4 });
      counters.forEach((el) => observer.observe(el));
    },
  };

  /** Products category tabs: animated scroll, scroll-spy, sliding indicator. */
  Drupal.behaviors.albaronCategoryTabs = {
    attach(context) {
      once('albaron-cat-tabs', '[data-cat-tabs]', context).forEach((nav) => {
        const track = nav.querySelector('.cat-tabs__track');
        const indicator = nav.querySelector('.cat-tabs__indicator');
        const tabs = [...nav.querySelectorAll('.cat-tabs__tab')];
        const sections = tabs.map((tab) => document.querySelector(tab.getAttribute('href')));
        const header = document.querySelector('.site-header');
        const reduced = window.matchMedia('(prefers-reduced-motion: reduce)');
        let active = -1;
        let lockUntil = 0;

        // Tabs stick right under the (sticky) site header.
        const offsets = () => {
          const headerH = header && getComputedStyle(header).position !== 'static' ? header.offsetHeight : 0;
          document.documentElement.style.setProperty('--cat-tabs-top', `${headerH}px`);
          // Sections start flush against the bottom edge of the tab bar.
          const offset = headerH + nav.offsetHeight - 1;
          document.documentElement.style.setProperty('--cat-offset', `${offset}px`);
          return offset;
        };

        const moveIndicator = () => {
          const tab = tabs[active];
          if (!tab || !indicator) {
            return;
          }
          indicator.style.setProperty('--ind-w', `${tab.offsetWidth}px`);
          indicator.style.setProperty('--ind-x', `${tab.offsetLeft}px`);
        };

        const setActive = (index) => {
          if (index === active || index < 0) {
            return;
          }
          active = index;
          tabs.forEach((tab, i) => {
            tab.classList.toggle('is-active', i === index);
            if (i === index) {
              tab.setAttribute('aria-current', 'true');
            } else {
              tab.removeAttribute('aria-current');
            }
          });
          moveIndicator();
          // Keep the active tab visible when the bar scrolls sideways (mobile).
          const tab = tabs[index];
          const left = tab.offsetLeft - (track.clientWidth - tab.offsetWidth) / 2;
          track.scrollTo({ left, behavior: reduced.matches ? 'auto' : 'smooth' });
        };

        const spy = () => {
          if (Date.now() < lockUntil) {
            return;
          }
          const line = offsets() + 24;
          let index = 0;
          sections.forEach((section, i) => {
            if (section && section.getBoundingClientRect().top <= line) {
              index = i;
            }
          });
          // At the very bottom the last section may never reach the line.
          if (window.innerHeight + window.scrollY >= document.documentElement.scrollHeight - 4) {
            index = sections.length - 1;
          }
          setActive(index);
        };

        tabs.forEach((tab, i) => {
          tab.addEventListener('click', (event) => {
            const section = sections[i];
            if (!section) {
              return;
            }
            event.preventDefault();
            const top = section.getBoundingClientRect().top + window.scrollY - offsets();
            // Don't let the spy fight the animated scroll.
            lockUntil = Date.now() + (reduced.matches ? 50 : 900);
            setActive(i);
            window.scrollTo({ top, behavior: reduced.matches ? 'auto' : 'smooth' });
            history.replaceState(null, '', tab.getAttribute('href'));
            section.classList.remove('cat-target-flash');
            void section.offsetWidth;
            section.classList.add('cat-target-flash');
            window.setTimeout(() => section.classList.remove('cat-target-flash'), 1500);
          });
        });

        let ticking = false;
        window.addEventListener('scroll', () => {
          if (!ticking) {
            ticking = true;
            window.setTimeout(() => {
              ticking = false;
              spy();
            }, 50);
          }
        }, { passive: true });
        window.addEventListener('resize', () => {
          offsets();
          moveIndicator();
        });

        offsets();
        setActive(0);
        spy();
        // Fonts can change tab widths after load.
        if (document.fonts && document.fonts.ready) {
          document.fonts.ready.then(moveIndicator);
        }
      });
    },
  };

  /** Reveal elements with [data-reveal] as they scroll into view. */
  Drupal.behaviors.albaronRevealEls = {
    attach(context) {
      const els = once('albaron-reveal-el', '[data-reveal]', context);
      if (!els.length) {
        return;
      }
      if (!('IntersectionObserver' in window)) {
        els.forEach((el) => el.classList.add('is-visible'));
        return;
      }
      const io = new IntersectionObserver(
        (entries, obs) => {
          entries.forEach((entry) => {
            if (entry.isIntersecting) {
              entry.target.classList.add('is-visible');
              obs.unobserve(entry.target);
            }
          });
        },
        { threshold: 0.12, rootMargin: '0px 0px -8% 0px' },
      );
      els.forEach((el) => io.observe(el));
    },
  };
})(Drupal, once);