document.addEventListener('DOMContentLoaded', () => {
  const grid = document.getElementById('masterProductGrid');
  const cards = Array.from(document.querySelectorAll('.build-card'));

  const MIN_QTY = 1;
  const MAX_QTY = 10;

  // Filter Checkboxes by Category
  const brandCheckboxes = document.querySelectorAll('input[name="brand_filter[]"]');
  const ledCheckboxes = document.querySelectorAll('input[name="led_filter[]"]');
  const allFilterCheckboxes = document.querySelectorAll('.sidebar-filters input[type="checkbox"]');

  const filterForm = document.getElementById('filterForm');
  const searchInput = document.getElementById('searchInput');
  const clearFiltersBtn = document.getElementById('clearFiltersBtn');
  const sortSelector = document.getElementById('sortSelector');
  const noResultsMsg = document.getElementById('noResultsMsg');
  const stepperLinks = document.querySelectorAll('.stepper-link');

  const btnSkip = document.getElementById('btnSkip');
  const btnNext = document.getElementById('btnNext');
  const btnBack = document.getElementById('btnBack');

  // Modal Elements
  const modal = document.getElementById('productModal');
  const modalCloseBtn = document.getElementById('modalCloseBtn');
  const modalImg = document.getElementById('modalImg');
  const modalTitle = document.getElementById('modalTitle');
  const modalPrice = document.getElementById('modalPrice');
  const modalDesc = document.getElementById('modalDesc');
  const modalSpecsTableBody = document.getElementById('modalSpecsTableBody');
  const modalSelectBtn = document.getElementById('modalSelectBtn');

  // Exit Modal Elements
  const exitModal = document.getElementById('exitModal');
  const exitModalCloseBtn = document.getElementById('exitModalCloseBtn');
  const exitYesBtn = document.getElementById('exitYesBtn');
  const exitNoBtn = document.getElementById('exitNoBtn');

  let selectedComponent = null;
  let selectedQty = 1;
  let activeCardForModal = null;

  // Always keep Finish button clickable on Cabinet Fans page
  if (btnNext) {
    btnNext.disabled = false;
  }

  // Lock / Unlock background page scroll while modal is open
  function lockPageScroll() {
    const scrollbarWidth = window.innerWidth - document.documentElement.clientWidth;
    if (scrollbarWidth > 0) {
      document.body.style.paddingRight = `${scrollbarWidth}px`;
    }
    document.documentElement.classList.add('modal-open');
    document.body.classList.add('modal-open');
  }

  function unlockPageScroll() {
    if (
      (modal && modal.classList.contains('active')) ||
      (exitModal && exitModal.classList.contains('active'))
    ) {
      return;
    }
    document.documentElement.classList.remove('modal-open');
    document.body.classList.remove('modal-open');
    document.body.style.paddingRight = '';
  }

  function updateCardQuantity(card, nextQty) {
    const qty = Math.min(MAX_QTY, Math.max(MIN_QTY, nextQty));
    card.dataset.qty = String(qty);

    const qtyValueEl = card.querySelector('.qty-value');
    const minusBtn = card.querySelector('.qty-minus');
    const plusBtn = card.querySelector('.qty-plus');

    if (qtyValueEl) qtyValueEl.textContent = String(qty);
    if (minusBtn) minusBtn.disabled = qty <= MIN_QTY;
    if (plusBtn) plusBtn.disabled = qty >= MAX_QTY;

    if (card.classList.contains('selected')) {
      selectedQty = qty;
    }
  }

  function getCheckedValues(nodeList) {
    return Array.from(nodeList)
      .filter(cb => cb.checked)
      .map(cb => cb.value.toLowerCase());
  }

  function matchesLedOption(ledTokens, title, specs, selectedLed) {
    if (ledTokens.length > 0) {
      return ledTokens.includes(selectedLed);
    }

    const ledSpecMatch = specs.match(/(?:^|\|)\s*(?:led|led\s*color|lighting|rgb)\s*:\s*([^|]+)/i);
    const ledContext = ledSpecMatch ? ledSpecMatch[1].trim() : '';

    if (selectedLed === 'argb') {
      return /\b(argb|a-rgb|add-rgb|addressable\s*rgb)\b/i.test(ledContext || title);
    }
    if (selectedLed === 'rgb') {
      const stripped = (ledContext || title).replace(/\b(argb|a-rgb|add-rgb|addressable\s*rgb)\b/gi, '');
      return /\brgb\b/i.test(stripped);
    }
    if (selectedLed === 'none-led') {
      return /^(?:none[\s-]*led|non[\s-]*led|no[\s-]*led)$/i.test(ledContext);
    }
    if (selectedLed === 'none') {
      return /^(?:none|no)$/i.test(ledContext);
    }
    if (ledContext) {
      return new RegExp(`\\b${selectedLed}\\b`, 'i').test(ledContext);
    }
    return new RegExp(`\\b${selectedLed}\\s*led\\b`, 'i').test(title);
  }

  // Client-Side Filter & Sort
  function applyFiltersAndSort() {
    const query = (searchInput ? searchInput.value : '').trim().toLowerCase();
    const selectedBrands = getCheckedValues(brandCheckboxes);
    const selectedLeds = getCheckedValues(ledCheckboxes);
    const sortValue = sortSelector ? sortSelector.value : 'default';

    let visibleCount = 0;

    cards.forEach(card => {
      const title = (card.dataset.title || '').toLowerCase();
      const brand = (card.dataset.brand || '').toLowerCase();
      const ledTokens = (card.dataset.led || '')
        .toLowerCase()
        .split(',')
        .map(s => s.trim())
        .filter(Boolean);
      const specs = (card.dataset.specs || '').toLowerCase();

      // 1. Search Query Match
      const matchesSearch = !query || title.includes(query) || specs.includes(query);

      // 2. Brand Match
      const matchesBrand = selectedBrands.length === 0 || selectedBrands.some(b => {
        if (b === 'cooler master') {
          return brand === 'cooler master' || /\bcooler\s*master\b/i.test(title) || /\bcooler\s*master\b/i.test(specs);
        }
        if (b === 'lian li') {
          return brand === 'lian li' || /\blian[\s-]*li\b/i.test(title) || /\blian[\s-]*li\b/i.test(specs);
        }
        return brand === b || title.includes(b) || specs.includes(b);
      });

      // 3. LED Match
      const matchesLed = selectedLeds.length === 0 || selectedLeds.some(ledOpt =>
        matchesLedOption(ledTokens, title, specs, ledOpt)
      );

      if (matchesSearch && matchesBrand && matchesLed) {
        card.style.display = '';
        visibleCount++;
      } else {
        card.style.display = 'none';
      }
    });

    const sortedCards = [...cards].sort((a, b) => {
      if (sortValue === 'price-asc') {
        return Number(a.dataset.numericPrice || 0) - Number(b.dataset.numericPrice || 0);
      } else if (sortValue === 'price-desc') {
        return Number(b.dataset.numericPrice || 0) - Number(a.dataset.numericPrice || 0);
      }
      return Number(a.dataset.id || 0) - Number(b.dataset.id || 0);
    });

    if (grid) {
      sortedCards.forEach(card => grid.appendChild(card));
    }
    if (noResultsMsg && grid) {
      grid.appendChild(noResultsMsg);
      noResultsMsg.style.display = visibleCount === 0 ? 'block' : 'none';
    }
  }

  if (filterForm) {
    filterForm.addEventListener('submit', (e) => {
      e.preventDefault();
      applyFiltersAndSort();
    });
  }

  if (searchInput) searchInput.addEventListener('input', applyFiltersAndSort);
  if (sortSelector) sortSelector.addEventListener('change', applyFiltersAndSort);

  allFilterCheckboxes.forEach(cb => {
    cb.addEventListener('change', applyFiltersAndSort);
  });

  if (clearFiltersBtn) {
    clearFiltersBtn.addEventListener('click', () => {
      if (searchInput) searchInput.value = '';
      allFilterCheckboxes.forEach(cb => { cb.checked = false; });
      if (sortSelector) sortSelector.value = 'default';
      applyFiltersAndSort();
    });
  }

  function showExitModal() {
    if (exitModal) {
      exitModal.classList.add('active');
      exitModal.setAttribute('aria-hidden', 'false');
      lockPageScroll();
    }
  }

  function closeExitModal() {
    if (exitModal) {
      exitModal.classList.remove('active');
      exitModal.setAttribute('aria-hidden', 'true');
    }
    unlockPageScroll();
  }

  if (exitModalCloseBtn) exitModalCloseBtn.addEventListener('click', closeExitModal);
  if (exitNoBtn) exitNoBtn.addEventListener('click', closeExitModal);
  if (exitModal) {
    exitModal.addEventListener('click', (e) => {
      if (e.target === exitModal) closeExitModal();
    });
  }

  if (exitYesBtn) {
    exitYesBtn.addEventListener('click', () => {
      window.location.href = 'Cabinet.php';
    });
  }

  // DIRECT NAVIGATION ON STEPPER LINKS
  stepperLinks.forEach(link => {
    link.addEventListener('click', (e) => {
      e.preventDefault();
      setTimeout(() => {
        window.location.href = link.href;
      }, 200);
    });
  });

  function toggleCardSelection(card) {
    const isAlreadySelected = card.classList.contains('selected');

    cards.forEach(c => {
      c.classList.remove('selected');
      const btn = c.querySelector('.select-btn');
      if (btn) btn.textContent = 'Select';
    });

    if (!isAlreadySelected) {
      card.classList.add('selected');
      const btn = card.querySelector('.select-btn');
      if (btn) btn.textContent = 'Selected ✓';
      selectedComponent = card.dataset.id;
      selectedQty = Number(card.dataset.qty || 1);
      if (modalSelectBtn) modalSelectBtn.textContent = 'Deselect Item';
    } else {
      selectedComponent = null;
      selectedQty = 1;
      if (modalSelectBtn) modalSelectBtn.textContent = 'Select for Build';
    }
  }

  function openModal(card) {
    activeCardForModal = card;
    const cardImg = card.querySelector('img');
    const fallbackUrl = card.dataset.fallbackImg || '';

    modalTitle.textContent = card.dataset.title || card.querySelector('h3').textContent;
    modalPrice.textContent = card.dataset.price || card.querySelector('.price').textContent;
    modalImg.onerror = () => {
      modalImg.onerror = null;
      if (fallbackUrl) modalImg.src = fallbackUrl;
    };
    modalImg.src = (cardImg && cardImg.currentSrc) ? cardImg.currentSrc : (card.dataset.img || '');

    if (modalDesc) {
      const desc = (card.dataset.desc || '').trim();
      modalDesc.textContent = desc;
      modalDesc.style.display = desc ? '' : 'none';
    }

    const specs = (card.dataset.specs || '').split('|');
    if (modalSpecsTableBody) {
      modalSpecsTableBody.innerHTML = '';
      specs.forEach(spec => {
        const trimmed = spec.trim();
        if (trimmed) {
          const row = document.createElement('tr');
          const colonIndex = trimmed.indexOf(':');

          if (colonIndex !== -1) {
            const key = trimmed.substring(0, colonIndex).trim();
            const value = trimmed.substring(colonIndex + 1).trim();

            const th = document.createElement('th');
            th.textContent = key;
            const td = document.createElement('td');
            td.textContent = value;

            row.appendChild(th);
            row.appendChild(td);
          } else {
            const td = document.createElement('td');
            td.colSpan = 2;
            td.textContent = trimmed;
            row.appendChild(td);
          }

          modalSpecsTableBody.appendChild(row);
        }
      });
    }

    if (modalSelectBtn) {
      modalSelectBtn.textContent = card.classList.contains('selected') ? 'Deselect Item' : 'Select for Build';
    }

    const specContainer = modal ? modal.querySelector('.modal-specs-table-container') : null;
    if (specContainer) specContainer.scrollTop = 0;

    if (modal) {
      modal.classList.add('active');
      modal.setAttribute('aria-hidden', 'false');
      lockPageScroll();
    }
  }

  function closeModal() {
    if (modal) {
      modal.classList.remove('active');
      modal.setAttribute('aria-hidden', 'true');
    }
    activeCardForModal = null;
    unlockPageScroll();
  }

  cards.forEach(card => {
    updateCardQuantity(card, Number(card.dataset.qty || 1));

    card.addEventListener('click', () => openModal(card));

    const qtyControl = card.querySelector('.qty-control');
    const minusBtn = card.querySelector('.qty-minus');
    const plusBtn = card.querySelector('.qty-plus');
    const selectBtn = card.querySelector('.select-btn');

    if (qtyControl) {
      qtyControl.addEventListener('click', (e) => e.stopPropagation());
    }
    if (minusBtn) {
      minusBtn.addEventListener('click', (e) => {
        e.stopPropagation();
        updateCardQuantity(card, Number(card.dataset.qty || 1) - 1);
      });
    }
    if (plusBtn) {
      plusBtn.addEventListener('click', (e) => {
        e.stopPropagation();
        updateCardQuantity(card, Number(card.dataset.qty || 1) + 1);
      });
    }
    if (selectBtn) {
      selectBtn.addEventListener('click', (e) => {
        e.stopPropagation();
        toggleCardSelection(card);
      });
    }
  });

  if (modalSelectBtn) {
    modalSelectBtn.addEventListener('click', () => {
      if (activeCardForModal) {
        toggleCardSelection(activeCardForModal);
        closeModal();
      }
    });
  }

  if (modalCloseBtn) modalCloseBtn.addEventListener('click', closeModal);
  if (modal) {
    modal.addEventListener('click', (e) => {
      if (e.target === modal) closeModal();
    });
  }

  document.addEventListener('keydown', (e) => {
    if (e.key === 'Escape') {
      if (modal && modal.classList.contains('active')) closeModal();
      if (exitModal && exitModal.classList.contains('active')) closeExitModal();
    }
  });

  if (btnBack) {
    btnBack.addEventListener('click', (e) => {
      e.preventDefault();
      window.location.href = 'Cabinet.php';
    });
  }

  // SKIP STEP WITHOUT SELECTING CABINET FANS
  if (btnSkip) {
    btnSkip.addEventListener('click', (e) => {
      e.preventDefault();
      selectedComponent = null;
      setTimeout(() => {
        window.location.href = 'Selected Products.php';
      }, 200);
    });
  }

  // ALWAYS CLICKABLE FINISH BUTTON
  if (btnNext) {
    btnNext.addEventListener('click', (e) => {
      e.preventDefault();
      setTimeout(() => {
        if (selectedComponent) {
          window.location.href = `Selected Products.php?comp_id=${selectedComponent}&qty=${selectedQty}`;
        } else {
          window.location.href = 'Selected Products.php';
        }
      }, 200);
    });
  }
});