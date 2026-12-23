document.addEventListener('DOMContentLoaded', () => {
  const grid = document.getElementById('masterProductGrid');
  const cards = Array.from(document.querySelectorAll('.build-card'));

  // Type Checkboxes & Conditional Filter Sections
  const typeAirCheckbox = document.getElementById('typeAirCooler');
  const typeLiquidCheckbox = document.getElementById('typeLiquidAioCooler');
  const airFiltersSection = document.getElementById('airFiltersSection');
  const liquidFiltersSection = document.getElementById('liquidFiltersSection');
  const coolerFilterHint = document.getElementById('coolerFilterHint');

  // Filter Checkboxes by Category
  const typeCheckboxes = document.querySelectorAll('input[name="type_filter[]"]');
  const airBrandCheckboxes = document.querySelectorAll('input[name="air_brand_filter[]"]');
  const airFanSizeCheckboxes = document.querySelectorAll('input[name="air_fansize_filter[]"]');
  const liquidBrandCheckboxes = document.querySelectorAll('input[name="liquid_brand_filter[]"]');
  const liquidRadSizeCheckboxes = document.querySelectorAll('input[name="liquid_radsize_filter[]"]');
  const liquidFanSizeCheckboxes = document.querySelectorAll('input[name="liquid_fansize_filter[]"]');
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
  let activeCardForModal = null;

  function updateNextButtonState() {
    if (!btnNext) return;
    btnNext.disabled = !selectedComponent;
  }
  updateNextButtonState();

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

  function getCheckedValues(nodeList) {
    return Array.from(nodeList)
      .filter(cb => cb.checked)
      .map(cb => cb.value.toLowerCase());
  }

  function uncheckAll(nodeList) {
    nodeList.forEach(cb => { cb.checked = false; });
  }

  // Show/hide Air Cooler & Liquid AIO Cooler filter blocks based on Type selection
  function updateConditionalSections() {
    const showAir = Boolean(typeAirCheckbox && typeAirCheckbox.checked);
    const showLiquid = Boolean(typeLiquidCheckbox && typeLiquidCheckbox.checked);

    if (airFiltersSection) {
      airFiltersSection.classList.toggle('visible', showAir);
      airFiltersSection.setAttribute('aria-hidden', String(!showAir));
      if (!showAir) {
        uncheckAll(airBrandCheckboxes);
        uncheckAll(airFanSizeCheckboxes);
      }
    }

    if (liquidFiltersSection) {
      liquidFiltersSection.classList.toggle('visible', showLiquid);
      liquidFiltersSection.setAttribute('aria-hidden', String(!showLiquid));
      if (!showLiquid) {
        uncheckAll(liquidBrandCheckboxes);
        uncheckAll(liquidRadSizeCheckboxes);
        uncheckAll(liquidFanSizeCheckboxes);
      }
    }

    if (coolerFilterHint) {
      coolerFilterHint.style.display = (showAir || showLiquid) ? 'none' : 'block';
    }
  }

  function matchesBrandList(brand, title, specs, selectedBrands) {
    if (selectedBrands.length === 0) return true;
    return selectedBrands.some(b => {
      if (b === 'cooler master') {
        return brand === 'cooler master' || /\bcooler\s*master\b/i.test(title) || /\bcooler\s*master\b/i.test(specs);
      }
      if (b === 'deepcool') {
        return brand === 'deepcool' || /\bdeep\s*cool\b/i.test(title) || /\bdeep\s*cool\b/i.test(specs);
      }
      return brand === b || title.includes(b) || specs.includes(b);
    });
  }

  function matchesMmSizeList(dataTokens, title, specs, selectedSizes) {
    if (selectedSizes.length === 0) return true;
    return selectedSizes.some(sz => {
      const normSz = sz.replace(/\s+/g, '');
      if (dataTokens.length > 0) {
        return dataTokens.includes(normSz);
      }
      const digits = normSz.replace(/mm$/i, '');
      const mmRegex = new RegExp(`(?<!\\d)${digits}\\s*mm\\b`, 'i');
      return mmRegex.test(title) || mmRegex.test(specs);
    });
  }

  // Client-Side Filter & Sort
  function applyFiltersAndSort() {
    const query = (searchInput ? searchInput.value : '').trim().toLowerCase();
    const selectedTypes = getCheckedValues(typeCheckboxes);
    const selectedAirBrands = getCheckedValues(airBrandCheckboxes);
    const selectedAirFanSizes = getCheckedValues(airFanSizeCheckboxes);
    const selectedLiquidBrands = getCheckedValues(liquidBrandCheckboxes);
    const selectedLiquidRadSizes = getCheckedValues(liquidRadSizeCheckboxes);
    const selectedLiquidFanSizes = getCheckedValues(liquidFanSizeCheckboxes);
    const sortValue = sortSelector ? sortSelector.value : 'default';

    let visibleCount = 0;

    cards.forEach(card => {
      const title = (card.dataset.title || '').toLowerCase();
      const type = (card.dataset.type || '').toLowerCase();
      const brand = (card.dataset.brand || '').toLowerCase();
      const radsizeTokens = (card.dataset.radsize || '')
        .toLowerCase()
        .split(',')
        .map(s => s.replace(/\s+/g, '').trim())
        .filter(Boolean);
      const fansizeTokens = (card.dataset.fansize || '')
        .toLowerCase()
        .split(',')
        .map(s => s.replace(/\s+/g, '').trim())
        .filter(Boolean);
      const specs = (card.dataset.specs || '').toLowerCase();

      // 1. Search Query Match
      const matchesSearch = !query || title.includes(query) || specs.includes(query);

      // 2. Type Match
      const matchesType = selectedTypes.length === 0 || selectedTypes.includes(type);

      // 3. Per-Type Sub-Filters Match
      let matchesSubFilters = true;
      if (type === 'air cooler') {
        matchesSubFilters =
          matchesBrandList(brand, title, specs, selectedAirBrands) &&
          matchesMmSizeList(fansizeTokens, title, specs, selectedAirFanSizes);
      } else if (type === 'liquid aio cooler') {
        matchesSubFilters =
          matchesBrandList(brand, title, specs, selectedLiquidBrands) &&
          matchesMmSizeList(radsizeTokens, title, specs, selectedLiquidRadSizes) &&
          matchesMmSizeList(fansizeTokens, title, specs, selectedLiquidFanSizes);
      }

      if (matchesSearch && matchesType && matchesSubFilters) {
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

  typeCheckboxes.forEach(cb => {
    cb.addEventListener('change', () => {
      updateConditionalSections();
      applyFiltersAndSort();
    });
  });

  allFilterCheckboxes.forEach(cb => {
    if (cb.name !== 'type_filter[]') {
      cb.addEventListener('change', applyFiltersAndSort);
    }
  });

  if (clearFiltersBtn) {
    clearFiltersBtn.addEventListener('click', () => {
      if (searchInput) searchInput.value = '';
      uncheckAll(allFilterCheckboxes);
      if (sortSelector) sortSelector.value = 'default';
      updateConditionalSections();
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
      window.location.href = 'Storage.php';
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
      if (modalSelectBtn) modalSelectBtn.textContent = 'Deselect Item';
    } else {
      selectedComponent = null;
      if (modalSelectBtn) modalSelectBtn.textContent = 'Select for Build';
    }

    updateNextButtonState();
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
    card.addEventListener('click', () => openModal(card));
    const selectBtn = card.querySelector('.select-btn');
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
      window.location.href = 'Storage.php';
    });
  }

  // SKIP STEP WITHOUT SELECTING CPU COOLER
  if (btnSkip) {
    btnSkip.addEventListener('click', (e) => {
      e.preventDefault();
      selectedComponent = null;
      setTimeout(() => {
        window.location.href = 'PSU.php';
      }, 200);
    });
  }

  // DIRECT NAVIGATION ON NEXT BUTTON (only when a component is selected)
  if (btnNext) {
    btnNext.addEventListener('click', (e) => {
      e.preventDefault();
      if (!selectedComponent) return;
      setTimeout(() => {
        window.location.href = 'PSU.php?comp_id=' + selectedComponent;
      }, 200);
    });
  }

  // Ensure initial hidden state on load
  updateConditionalSections();
});