const $=(s,c=document)=>c.querySelector(s), $$=(s,c=document)=>[...c.querySelectorAll(s)];

if (document.documentElement.classList.contains('intro-loading')) {
  const desktopHero = matchMedia('(min-width: 1024px) and (pointer: fine)').matches;
  const hero = $('.desktop-story')
    ? $(desktopHero ? '.scene-1 img' : '.mobile-hero img')
    : $('.page-hero img');
  const minimum = setTimeout(async () => {
    try {
      await hero?.decode();
    } catch {
      // A failed image should not hold the intro open.
    }
    closeIntro();
  }, 260);
  const deadline = setTimeout(closeIntro, 1000);
  addEventListener('focusin', closeIntro, { once: true });
  addEventListener('pointerdown', closeIntro, { once: true });
  addEventListener('pagehide', closeIntro, { once: true });

  function closeIntro() {
    clearTimeout(minimum);
    clearTimeout(deadline);
    document.documentElement.classList.remove('intro-loading');
    removeEventListener('focusin', closeIntro);
    removeEventListener('pointerdown', closeIntro);
    removeEventListener('pagehide', closeIntro);
  }
}

const header=$('.site-header');
const onScroll=()=>header?.classList.toggle('scrolled',scrollY>30);
addEventListener('scroll',onScroll,{passive:true});onScroll();

for (const disclosure of $$('.footer-disclosure')) {
  disclosure.addEventListener('click', () => {
    const expanded = disclosure.getAttribute('aria-expanded') === 'true';
    disclosure.setAttribute('aria-expanded', String(!expanded));
  });
  disclosure.removeAttribute('hidden');
}

const toggle=$('.menu-toggle'), panel=$('.mobile-panel');
if (toggle && panel) {
  const links = $$('a[href]', panel);
  panel.id = 'mobile-navigation';
  panel.inert = true;
  toggle.setAttribute('aria-controls', panel.id);

  const setMenu = (open, restoreFocus = true) => {
    panel.classList.toggle('open', open);
    panel.inert = !open;
    toggle.setAttribute('aria-expanded', String(open));
    toggle.setAttribute('aria-label', open ? 'Cerrar menú' : 'Abrir menú');
    document.body.classList.toggle('menu-open', open);
    if (open) {
      panel.scrollTop = 0;
      links[0]?.focus({ preventScroll: true });
    } else if (restoreFocus) {
      toggle.focus({ preventScroll: true });
    }
  };
  toggle.addEventListener('click', () => setMenu(panel.inert));
  links.forEach(link => link.addEventListener('click', () => setMenu(false, false)));
  addEventListener('resize', () => {
    if (!panel.inert && !toggle.getClientRects().length) setMenu(false, false);
  });
  addEventListener('keydown', event => {
    if (panel.inert) return;
    if (event.key === 'Escape') {
      event.preventDefault();
      setMenu(false);
    } else if (event.key === 'Tab') {
      const first = toggle;
      const last = links.at(-1) ?? toggle;
      if (!([toggle, ...links].includes(document.activeElement)) ||
          (event.shiftKey && document.activeElement === first) ||
          (!event.shiftKey && document.activeElement === last)) {
        event.preventDefault();
        (event.shiftKey ? last : first).focus();
      }
    }
  });
}

const cleanPath=p=>p.replace(/^\/familyhold-web/,'').replace(/index\.html$/,'')||'/';
const route=cleanPath(location.pathname);
$$('[data-nav], .mobile-links a:not(.btn)').forEach(a=>{const p=cleanPath(new URL(a.href).pathname);if((route==='/'&&p==='/')||(route!=='/'&&p===route))a.setAttribute('aria-current','page')});

if ('IntersectionObserver' in window && !matchMedia('(prefers-reduced-motion: reduce)').matches) {
  const observer = new IntersectionObserver(entries => {
    for (const entry of entries) {
      if (!entry.isIntersecting) continue;
      const element = entry.target;
      observer.unobserve(element);
      if (element instanceof HTMLImageElement) {
        const revealImage = () => {
          if (element.naturalWidth) element.classList.add('image-visible');
        };
        if (element.complete) revealImage();
        else element.addEventListener('load', revealImage, { once: true });
      } else {
        element.classList.add('visible');
      }
    }
  }, { threshold: .12 });
  $$('.reveal, .section-actions, main img:not(.scene-media img), .footer-identity img').forEach(element => {
    if (element.matches('.section-actions') && element.closest('.page-hero')) return;
    observer.observe(element);
  });
}

$$('.faq-button').forEach(btn=>btn.addEventListener('click',()=>{const item=btn.closest('.faq-item'),open=item.classList.toggle('open');btn.setAttribute('aria-expanded',String(open))}));

const story = $('.desktop-story');
if (story) {
  const scenes = $$('.story-scene', story);
  const progress = $('.story-progress strong', story);
  const desktopMotion = matchMedia('(min-width:1024px) and (pointer:fine) and (prefers-reduced-motion:no-preference)');
  let frame = 0;
  let activeScene = -1;

  function updateStory() {
    frame = 0;
    const range = Math.max(1, story.offsetHeight - innerHeight);
    const fraction = Math.max(0, -story.getBoundingClientRect().top / range);
    const index = desktopMotion.matches ? Math.min(scenes.length - 1, Math.floor(fraction * scenes.length)) : -1;
    if (index === activeScene) return;
    activeScene = index;
    scenes.forEach((scene, position) => {
      scene.classList.toggle('active', position === Math.max(0, index));
      scene.inert = index >= 0 && position !== index;
    });
    if (progress) progress.textContent = String(Math.max(0, index) + 1).padStart(2, '0');
  }

  function queueStoryUpdate() {
    if (!frame) frame = requestAnimationFrame(updateStory);
  }

  addEventListener('scroll', queueStoryUpdate, { passive: true });
  addEventListener('resize', queueStoryUpdate);
  desktopMotion.addEventListener('change', queueStoryUpdate);
  updateStory();
}

const year=$('[data-year]');if(year)year.textContent=new Date().getFullYear();

// Smooth desktop wheel input while preserving native touch, anchors and keyboard scrolling.
const smoothWheel = matchMedia('(hover: hover) and (pointer: fine) and (prefers-reduced-motion: no-preference)');
let wheelMotion;
let wheelModule;

async function syncWheelMotion() {
  if (!smoothWheel.matches) {
    wheelMotion?.destroy();
    wheelMotion = undefined;
    return;
  }
  wheelModule ??= import('./vendor/lenis-1.3.30.js').catch(() => undefined);
  const library = await wheelModule;
  if (!library || !smoothWheel.matches || wheelMotion) return;
  wheelMotion = new library.default({
    autoRaf: true,
    syncTouch: false,
    lerp: .085,
    wheelMultiplier: .76,
    allowNestedScroll: true,
    prevent: node => node.matches('input, textarea, select, [contenteditable], dialog, .mobile-panel'),
    virtualScroll: ({ deltaY, event }) => {
      if (event.type !== 'wheel' || event.ctrlKey || event.shiftKey || document.body.classList.contains('menu-open')) {
        return false;
      }
      if (wheelMotion.isScrolling === 'smooth' && deltaY * wheelMotion.velocity < 0) stopWheelMotion();
    },
  });
}

function stopWheelMotion() {
  if (wheelMotion?.isScrolling === 'smooth') wheelMotion.scrollTo(scrollY, { immediate: true });
}

smoothWheel.addEventListener('change', syncWheelMotion);
syncWheelMotion();
addEventListener('keydown', event => {
  if (['ArrowUp', 'ArrowDown', 'PageUp', 'PageDown', 'Home', 'End', ' '].includes(event.key)) stopWheelMotion();
});
addEventListener('click', event => {
  if (event.target.closest?.('a[href], .menu-toggle')) stopWheelMotion();
}, { capture: true });
