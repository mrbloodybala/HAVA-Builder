document.addEventListener('DOMContentLoaded', () => {
  const BUILD_STORAGE_KEY = 'hava_pc_build';
  const fileName = decodeURIComponent(window.location.pathname)
    .split('/')
    .pop()
    .toLowerCase();

  let pageKey = null;
  if (fileName === 'cpu.php') pageKey = 'cpu';
  else if (fileName === 'gpu.php') pageKey = 'gpu';
  else if (fileName === 'motherboard.php') pageKey = 'motherboard';
  else if (fileName === 'ram.php') pageKey = 'ram';
  else if (fileName === 'storage.php') pageKey = 'storage';
  else if (fileName === 'cpu cooler.php' || fileName === 'cooler.php') pageKey = 'cpucooler';
  else if (fileName === 'psu.php') pageKey = 'psu';
  else if (fileName === 'cabinet.php') pageKey = 'cabinet';
  else if (fileName === 'cabinet fans.php' || fileName === 'cabinetfans.php') pageKey = 'cabinetfans';

  if (!pageKey) return;

  let isRestoring = false;

  function loadBuild() {
    try {
      const parsed = JSON.parse(localStorage.getItem(BUILD_STORAGE_KEY));
      return parsed && typeof parsed === 'object' ? parsed : {};
    } catch {
      return {};
    }
  }

  function saveBuild(state) {
    localStorage.setItem(BUILD_STORAGE_KEY, JSON.stringify(state));
  }

  function extractCardData(card) {
    const imgEl = card.querySelector('img');
    const priceText =
      card.dataset.price ||
      (card.querySelector('.price, .cpu_price')?.textContent.trim() || '₹0');
    const numericPrice =
      Number(card.dataset.numericPrice) ||
      Number(priceText.replace(/[^0-9]/g, '')) ||
      0;

    return {
      id: Number(card.dataset.id || 0),
      name: card.dataset.title || (card.querySelector('h3')?.textContent.trim() || ''),
      price: priceText,
      numeric_price: numericPrice,
      img: card.dataset.img || (imgEl ? imgEl.getAttribute('src') || '' : ''),
      fallback_img: card.dataset.fallbackImg || (imgEl ? imgEl.dataset.fallback || '' : ''),
      qty: Math.max(1, Number(card.dataset.qty || 1))
    };
  }

  function syncCurrentPageSelections() {
    if (isRestoring) return;
    const state = loadBuild();

    if (pageKey === 'storage') {
      const selectedCards = document.querySelectorAll('.build-card.selected');
      let ssd = null;
      let hdd = null;
      selectedCards.forEach((card) => {
        const type = (card.dataset.type || '').toLowerCase();
        if (type === 'internal hdd') hdd = extractCardData(card);
        else ssd = extractCardData(card);
      });
      if (ssd) state.ssd = ssd;
      else delete state.ssd;

      if (hdd) state.hdd = hdd;
      else delete state.hdd;
    } else {
      const selectedCard = document.querySelector('.build-card.selected');
      if (selectedCard) {
        state[pageKey] = extractCardData(selectedCard);
      } else {
        delete state[pageKey];
      }
    }

    saveBuild(state);
  }

  // Watch DOM changes on product cards (works regardless of e.stopPropagation())
  const grid = document.getElementById('masterProductGrid');
  if (grid && 'MutationObserver' in window) {
    const observer = new MutationObserver(() => {
      syncCurrentPageSelections();
    });
    observer.observe(grid, {
      subtree: true,
      attributes: true,
      attributeFilter: ['class', 'data-qty']
    });
  }

  // Capture-phase click listener (runs BEFORE e.stopPropagation() on buttons)
  document.addEventListener(
    'click',
    (e) => {
      if (e.target.closest('#btnSkip')) {
        const state = loadBuild();
        if (pageKey === 'storage') {
          delete state.ssd;
          delete state.hdd;
        } else {
          delete state[pageKey];
        }
        saveBuild(state);
        return;
      }

      if (e.target.closest('.select-btn, .modal-select-action, .qty-btn, .pill-clear-btn, #btnNext')) {
        setTimeout(syncCurrentPageSelections, 30);
      }
    },
    true
  );

  // Restore previously selected card(s) when returning to a page
  function restoreCardByData(savedItem, expectedType = null) {
    if (!savedItem || !savedItem.id) return;
    const cards = Array.from(document.querySelectorAll('.build-card'));
    const match = cards.find((card) => {
      const sameId = Number(card.dataset.id) === Number(savedItem.id);
      if (!sameId) return false;
      if (expectedType) {
        return (card.dataset.type || '').toLowerCase() === expectedType;
      }
      return true;
    });

    if (!match) return;

    const targetQty = Math.max(1, Number(savedItem.qty || 1));
    const plusBtn = match.querySelector('.qty-plus');
    if (plusBtn && targetQty > 1) {
      for (let i = 1; i < targetQty; i++) {
        plusBtn.click();
      }
    }

    const selectBtn = match.querySelector('.select-btn');
    if (selectBtn && !match.classList.contains('selected')) {
      selectBtn.click();
    }
  }

  setTimeout(() => {
    const state = loadBuild();
    isRestoring = true;
    if (pageKey === 'storage') {
      restoreCardByData(state.ssd, 'internal ssd');
      restoreCardByData(state.hdd, 'internal hdd');
    } else {
      restoreCardByData(state[pageKey]);
    }
    isRestoring = false;
  }, 60);
});