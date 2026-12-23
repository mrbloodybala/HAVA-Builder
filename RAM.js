document.addEventListener('DOMContentLoaded', () => {
  const grid = document.getElementById('masterProductGrid');
  const cards = Array.from(document.querySelectorAll('.build-card'));

  // Filter Checkboxes by Category
  const brandCheckboxes = document.querySelectorAll('input[name="brand_filter[]"]');
  const memTypeCheckboxes = document.querySelectorAll('input[name="memtype_filter[]"]');
  const capacityCheckboxes = document.querySelectorAll('input[name="capacity_filter[]"]');
  const kitTypeCheckboxes = document.querySelectorAll('input[name="kittype_filter[]"]');
  const allFilterCheckboxes = document.querySelectorAll('.sidebar-filters input[type="checkbox"]');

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

  // Client-Side Filter & Sort
  function applyFiltersAndSort() {
    const query = (searchInput ? searchInput.value : '').trim().toLowerCase();
    const selectedBrands = getCheckedValues(brandCheckboxes);
    const selectedMemTypes = getCheckedValues(memTypeCheckboxes);
    const selectedCapacities = getCheckedValues(capacityCheckboxes);
    const selectedKitTypes = getCheckedValues(kitTypeCheckboxes);
    const sortValue = sortSelector ? sortSelector.value : 'default';

    let visibleCount = 0;

    cards.forEach(card => {
      const title = (card.dataset.title || '').toLowerCase();
      const brand = (card.dataset.brand || '').toLowerCase();
      const memtype = (card.dataset.memtype || '').toLowerCase();
      const capacity = (card.dataset.capacity || '').toLowerCase().replace(/\s+/g, '');
      const kittype = (card.dataset.kittype || '').toLowerCase().replace(/\s+/g, '');
      const specs = (card.dataset.specs || '').toLowerCase();

      // 1. Search Query Match
      const matchesSearch = !query || title.includes(query) || specs.includes(query);

      // 2. Brand Match
      const matchesBrand = selectedBrands.length === 0 || selectedBrands.some(b => {
        if (b === 'g.skill') {
          return brand === 'g.skill' || brand === 'gskill' || /\bg\.?\s*skill\b/i.test(title) || /\bg\.?\s*skill\b/i.test(specs);
        }
        if (b === 'kingston') {
          return brand === 'kingston' || title.includes('kingston') || title.includes('hyperx') || specs.includes('kingston');
        }
        return brand === b || title.includes(b) || specs.includes(b);
      });

      // 3. Memory Type Match (exact word boundary keeps DDR3 separate from DDR3L)
      const matchesMemType = selectedMemTypes.length === 0 || selectedMemTypes.some(mt => {
        if (memtype) return memtype === mt;
        const memRegex = new RegExp(`\\b${mt}\\b`, 'i');
        return memRegex.test(specs) || memRegex.test(title);
      });

      // 4. Capacity Match (exact match prevents 2GB from matching 32GB/128GB)
      const matchesCapacity = selectedCapacities.length === 0 || selectedCapacities.some(cap => {
        const normCap = cap.replace(/\s+/g, '');
        if (capacity) return capacity === normCap;
        const digits = normCap.replace(/gb$/i, '');
        const capRegex = new RegExp(`\\b${digits}\\s*gb\\b`, 'i');
        return capRegex.test(title) || capRegex.test(specs);
      });

      // 5. Kit Type Match (handles both "16GBx2" and "2x16GB" formats)
      const matchesKitType = selectedKitTypes.length === 0 || selectedKitTypes.some(kit => {
        const normKit = kit.replace(/\s+/g, '');
        if (kittype) return kittype === normKit;
        const parts = normKit.match(/^(\d+)gbx(\d+)$/i);
        if (!parts) return false;
        const size = parts[1];
        const count = parts[2];
        const reA = new RegExp(`\\b${size}\\s*gb\\s*[x×*]\\s*${count}\\b`, 'i');
        const reB = new RegExp(`\\b${count}\\s*[x×*]\\s*${size}\\s*gb\\b`, 'i');
        return reA.test(title) || reA.test(specs) || reB.test(title) || reB.test(specs);
      });

      if (matchesSearch && matchesBrand && matchesMemType && matchesCapacity && matchesKitType) {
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
      window.location.href = 'Motherboard.php';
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
      window.location.href = 'Motherboard.php';
    });
  }

  // DIRECT NAVIGATION ON NEXT BUTTON (only when a component is selected)
  if (btnNext) {
    btnNext.addEventListener('click', (e) => {
      e.preventDefault();
      if (!selectedComponent) return;
      setTimeout(() => {
        window.location.href = 'Storage.php?comp_id=' + selectedComponent;
      }, 200);
    });
  }
});