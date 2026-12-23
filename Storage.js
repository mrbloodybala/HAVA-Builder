document.addEventListener('DOMContentLoaded', () => {
  const grid = document.getElementById('masterProductGrid');
  const cards = Array.from(document.querySelectorAll('.build-card'));

  const MIN_QTY = 1;
  const MAX_QTY = 4;

  // Type Checkboxes & Conditional Filter Sections
  const typeSsdCheckbox = document.getElementById('typeInternalSsd');
  const typeHddCheckbox = document.getElementById('typeInternalHdd');
  const ssdFiltersSection = document.getElementById('ssdFiltersSection');
  const hddFiltersSection = document.getElementById('hddFiltersSection');
  const storageFilterHint = document.getElementById('storageFilterHint');

  // Filter Checkboxes by Category
  const typeCheckboxes = document.querySelectorAll('input[name="type_filter[]"]');
  const ssdBrandCheckboxes = document.querySelectorAll('input[name="ssd_brand_filter[]"]');
  const ssdCapacityCheckboxes = document.querySelectorAll('input[name="ssd_capacity_filter[]"]');
  const hddBrandCheckboxes = document.querySelectorAll('input[name="hdd_brand_filter[]"]');
  const hddCapacityCheckboxes = document.querySelectorAll('input[name="hdd_capacity_filter[]"]');
  const allFilterCheckboxes = document.querySelectorAll('.sidebar-filters input[type="checkbox"]');

  // Dual-Selection Status Pills
  const ssdStatusPill = document.getElementById('ssdStatusPill');
  const ssdStatusText = document.getElementById('ssdStatusText');
  const clearSsdBtn = document.getElementById('clearSsdBtn');
  const hddStatusPill = document.getElementById('hddStatusPill');
  const hddStatusText = document.getElementById('hddStatusText');
  const clearHddBtn = document.getElementById('clearHddBtn');
  const totalSelectedBadge = document.getElementById('totalSelectedBadge');

  const filterForm = document.getElementById('filterForm');
  const searchInput = document.getElementById('searchInput');
  const clearFiltersBtn = document.getElementById('clearFiltersBtn');
  const sortSelector = document.getElementById('sortSelector');
  const noResultsMsg = document.getElementById('noResultsMsg');
  const stepperLinks = document.querySelectorAll('.stepper-link');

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

  // Independent selection slots: BOTH 1 Internal SSD AND 1 Internal HDD required
  let selectedSsd = null;
  let selectedHdd = null;
  let activeCardForModal = null;

  function getCardType(card) {
    return (card.dataset.type || '').toLowerCase() === 'internal hdd'
      ? 'internal hdd'
      : 'internal ssd';
  }

  // Strictly requires BOTH 1 Internal SSD and 1 Internal HDD to unlock Next button
  function updateNextButtonState() {
    if (!btnNext) return;
    btnNext.disabled = !(selectedSsd && selectedHdd);
  }

  function updateSelectionSummary() {
    const count = (selectedSsd ? 1 : 0) + (selectedHdd ? 1 : 0);

    if (ssdStatusPill && ssdStatusText) {
      ssdStatusPill.classList.toggle('active-ssd', Boolean(selectedSsd));
      ssdStatusText.textContent = selectedSsd
        ? `SSD: 1/1 (×${selectedSsd.qty})`
        : 'SSD: 0/1';
      ssdStatusPill.title = selectedSsd ? selectedSsd.title : 'No Internal SSD selected';
    }
    if (clearSsdBtn) {
      clearSsdBtn.style.display = selectedSsd ? 'inline-block' : 'none';
    }

    if (hddStatusPill && hddStatusText) {
      hddStatusPill.classList.toggle('active-hdd', Boolean(selectedHdd));
      hddStatusText.textContent = selectedHdd
        ? `HDD: 1/1 (×${selectedHdd.qty})`
        : 'HDD: 0/1';
      hddStatusPill.title = selectedHdd ? selectedHdd.title : 'No Internal HDD selected';
    }
    if (clearHddBtn) {
      clearHddBtn.style.display = selectedHdd ? 'inline-block' : 'none';
    }

    if (totalSelectedBadge) {
      totalSelectedBadge.textContent = `Selected: ${count} / 2`;
      totalSelectedBadge.classList.toggle('has-items', count === 2);
    }

    updateNextButtonState();
  }

  function clearSelectionByType(targetType) {
    cards.forEach(c => {
      if (getCardType(c) === targetType) {
        c.classList.remove('selected');
        const btn = c.querySelector('.select-btn');
        if (btn) btn.textContent = 'Select';
      }
    });

    if (targetType === 'internal ssd') {
      selectedSsd = null;
    } else {
      selectedHdd = null;
    }

    if (activeCardForModal && getCardType(activeCardForModal) === targetType && modalSelectBtn) {
      modalSelectBtn.textContent = 'Select for Build';
    }

    updateSelectionSummary();
  }

  if (clearSsdBtn) {
    clearSsdBtn.addEventListener('click', (e) => {
      e.preventDefault();
      clearSelectionByType('internal ssd');
    });
  }

  if (clearHddBtn) {
    clearHddBtn.addEventListener('click', (e) => {
      e.preventDefault();
      clearSelectionByType('internal hdd');
    });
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
      const type = getCardType(card);
      if (type === 'internal ssd' && selectedSsd) {
        selectedSsd.qty = qty;
      } else if (type === 'internal hdd' && selectedHdd) {
        selectedHdd.qty = qty;
      }
      updateSelectionSummary();
    }
  }

  function getCheckedValues(nodeList) {
    return Array.from(nodeList)
      .filter(cb => cb.checked)
      .map(cb => cb.value.toLowerCase());
  }

  function uncheckAll(nodeList) {
    nodeList.forEach(cb => { cb.checked = false; });
  }

  // Show/hide SSD & HDD filter blocks based on Type selection
  function updateConditionalSections() {
    const showSsd = Boolean(typeSsdCheckbox && typeSsdCheckbox.checked);
    const showHdd = Boolean(typeHddCheckbox && typeHddCheckbox.checked);

    if (ssdFiltersSection) {
      ssdFiltersSection.classList.toggle('visible', showSsd);
      ssdFiltersSection.setAttribute('aria-hidden', String(!showSsd));
      if (!showSsd) {
        uncheckAll(ssdBrandCheckboxes);
        uncheckAll(ssdCapacityCheckboxes);
      }
    }

    if (hddFiltersSection) {
      hddFiltersSection.classList.toggle('visible', showHdd);
      hddFiltersSection.setAttribute('aria-hidden', String(!showHdd));
      if (!showHdd) {
        uncheckAll(hddBrandCheckboxes);
        uncheckAll(hddCapacityCheckboxes);
      }
    }

    if (storageFilterHint) {
      storageFilterHint.style.display = (showSsd || showHdd) ? 'none' : 'block';
    }
  }

  function escapeRegex(str) {
    return str.replace(/[.*+?^${}()|[\]\\]/g, '\\$&');
  }

  function matchesBrandList(brand, title, specs, selectedBrands) {
    if (selectedBrands.length === 0) return true;
    return selectedBrands.some(b => {
      if (b === 'western digital') {
        return (
          brand === 'western digital' ||
          brand === 'wd' ||
          title.includes('western digital') ||
          /\bwd\b/i.test(title) ||
          specs.includes('western digital') ||
          /\bwd\b/i.test(specs)
        );
      }
      if (b === 'kingston') {
        return (
          brand === 'kingston' ||
          title.includes('kingston') ||
          title.includes('hyperx') ||
          specs.includes('kingston')
        );
      }
      return brand === b || title.includes(b) || specs.includes(b);
    });
  }

  function matchesCapacityList(capacityTokens, title, specs, selectedCapacities) {
    if (selectedCapacities.length === 0) return true;
    return selectedCapacities.some(cap => {
      const normCap = cap.replace(/\s+/g, '');
      if (capacityTokens.length > 0) {
        return capacityTokens.includes(normCap);
      }
      const m = normCap.match(/^(\d+(?:\.\d+)?)(tb|gb)$/i);
      if (!m) return false;
      const numEscaped = escapeRegex(m[1]);
      const unit = m[2];
      const capRegex = new RegExp(`(?<![\\d.])${numEscaped}\\s*${unit}\\b`, 'i');
      return capRegex.test(title) || capRegex.test(specs);
    });
  }

  // Client-Side Filter & Sort
  function applyFiltersAndSort() {
    const query = (searchInput ? searchInput.value : '').trim().toLowerCase();
    const selectedTypes = getCheckedValues(typeCheckboxes);
    const selectedSsdBrands = getCheckedValues(ssdBrandCheckboxes);
    const selectedSsdCapacities = getCheckedValues(ssdCapacityCheckboxes);
    const selectedHddBrands = getCheckedValues(hddBrandCheckboxes);
    const selectedHddCapacities = getCheckedValues(hddCapacityCheckboxes);
    const sortValue = sortSelector ? sortSelector.value : 'default';

    let visibleCount = 0;

    cards.forEach(card => {
      const title = (card.dataset.title || '').toLowerCase();
      const type = getCardType(card);
      const brand = (card.dataset.brand || '').toLowerCase();
      const capacityTokens = (card.dataset.capacity || '')
        .toLowerCase()
        .split(',')
        .map(s => s.replace(/\s+/g, '').trim())
        .filter(Boolean);
      const specs = (card.dataset.specs || '').toLowerCase();

      // 1. Search Query Match
      const matchesSearch = !query || title.includes(query) || specs.includes(query);

      // 2. Type Match
      const matchesType = selectedTypes.length === 0 || selectedTypes.includes(type);

      // 3. Per-Type Brand & Capacity Match
      let matchesSubFilters = true;
      if (type === 'internal ssd') {
        matchesSubFilters =
          matchesBrandList(brand, title, specs, selectedSsdBrands) &&
          matchesCapacityList(capacityTokens, title, specs, selectedSsdCapacities);
      } else if (type === 'internal hdd') {
        matchesSubFilters =
          matchesBrandList(brand, title, specs, selectedHddBrands) &&
          matchesCapacityList(capacityTokens, title, specs, selectedHddCapacities);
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
      window.location.href = 'RAM.php';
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

  // Select/deselect 1 Internal SSD AND 1 Internal HDD independently
  function toggleCardSelection(card) {
    const type = getCardType(card);
    const isAlreadySelected = card.classList.contains('selected');

    // Clear only cards of the same storage type so the other type stays selected
    cards.forEach(c => {
      if (getCardType(c) === type) {
        c.classList.remove('selected');
        const btn = c.querySelector('.select-btn');
        if (btn) btn.textContent = 'Select';
      }
    });

    if (!isAlreadySelected) {
      card.classList.add('selected');
      const btn = card.querySelector('.select-btn');
      if (btn) btn.textContent = 'Selected ✓';

      const picked = {
        id: card.dataset.id,
        qty: Number(card.dataset.qty || 1),
        title: card.dataset.title || '',
      };

      if (type === 'internal ssd') {
        selectedSsd = picked;
      } else {
        selectedHdd = picked;
      }

      if (modalSelectBtn) modalSelectBtn.textContent = 'Deselect Item';
    } else {
      if (type === 'internal ssd') {
        selectedSsd = null;
      } else {
        selectedHdd = null;
      }

      if (modalSelectBtn) modalSelectBtn.textContent = 'Select for Build';
    }

    updateSelectionSummary();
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
      window.location.href = 'RAM.php';
    });
  }

  // DIRECT NAVIGATION ON NEXT BUTTON (strictly requires BOTH 1 SSD & 1 HDD)
  if (btnNext) {
    btnNext.addEventListener('click', (e) => {
      e.preventDefault();
      if (!selectedSsd || !selectedHdd) return;

      const params = new URLSearchParams();
      params.set('ssd_id', selectedSsd.id);
      params.set('ssd_qty', String(selectedSsd.qty));
      params.set('hdd_id', selectedHdd.id);
      params.set('hdd_qty', String(selectedHdd.qty));

      setTimeout(() => {
        window.location.href = `CPU Cooler.php?${params.toString()}`;
      }, 200);
    });
  }

  // Initialize hidden filter state and selection summary on load
  updateConditionalSections();
  updateSelectionSummary();
});