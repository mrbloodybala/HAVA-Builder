document.addEventListener('DOMContentLoaded', () => {
  const grid = document.getElementById('masterProductGrid');
  const cards = Array.from(document.querySelectorAll('.build-card'));
  const checkboxes = document.querySelectorAll('input[name="ptype_filter[]"]');
  const brandCheckboxes = document.querySelectorAll('input[name="brand_filter[]"]');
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

  // Client-Side Filter & Sort
  function applyFiltersAndSort() {
    const query = (searchInput ? searchInput.value : '').trim().toLowerCase();
    const selectedBrands = Array.from(brandCheckboxes)
      .filter(cb => cb.checked)
      .map(cb => cb.value.toLowerCase());

    const selectedPtypes = Array.from(checkboxes)
      .filter(cb => cb.checked)
      .map(cb => cb.value.toLowerCase());

    const sortValue = sortSelector ? sortSelector.value : 'default';

    let visibleCount = 0;

    cards.forEach(card => {
      const title = (card.dataset.title || '').toLowerCase();
      const brand = (card.dataset.brand || '').toLowerCase();
      const ptype = (card.dataset.ptype || '').toLowerCase();

      const matchesSearch =
        !query ||
        title.includes(query) ||
        brand.includes(query) ||
        ptype.includes(query);

      const matchesPtypeFn = (pt) => {
        if (pt === 'a-series' || pt === 'a series') {
          return (
            ptype.includes('a-series') ||
            ptype.includes('a series') ||
            /\ba[4-9]\b|\ba1[0-2]\b/i.test(ptype) ||
            /\ba[4-9]\b|\ba1[0-2]\b/i.test(title)
          );
        }
        return ptype.includes(pt) || title.includes(pt);
      };

      let matchesCategory = true;
      if (selectedBrands.length > 0 || selectedPtypes.length > 0) {
        const inSelectedBrand = selectedBrands.includes(brand);
        const inSelectedPtype = selectedPtypes.some(matchesPtypeFn);
        matchesCategory = inSelectedBrand || inSelectedPtype;
      }

      if (matchesSearch && matchesCategory) {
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

  if (searchInput) {
    searchInput.addEventListener('input', applyFiltersAndSort);
  }

  if (sortSelector) {
    sortSelector.addEventListener('change', applyFiltersAndSort);
  }

  // Toggle all sub-checkboxes when "All AMD" or "All Intel" is clicked
  brandCheckboxes.forEach(brandCb => {
    brandCb.addEventListener('change', () => {
      const targetBrand = brandCb.value;
      const relatedSubCheckboxes = document.querySelectorAll(
        `input[name="ptype_filter[]"][data-brand="${targetBrand}"]`
      );

      relatedSubCheckboxes.forEach(cb => {
        cb.checked = brandCb.checked;
      });

      applyFiltersAndSort();
    });
  });

  // Uncheck parent "All AMD" / "All Intel" if a single sub-series is unchecked
  checkboxes.forEach(cb => {
    cb.addEventListener('change', () => {
      const brandVal = cb.dataset.brand;
      if (brandVal && !cb.checked) {
        const parentBrandCb = document.querySelector(
          `input[name="brand_filter[]"][value="${brandVal}"]`
        );
        if (parentBrandCb) parentBrandCb.checked = false;
      }
      applyFiltersAndSort();
    });
  });

  if (clearFiltersBtn) {
    clearFiltersBtn.addEventListener('click', () => {
      if (searchInput) searchInput.value = '';
      brandCheckboxes.forEach(cb => { cb.checked = false; });
      checkboxes.forEach(cb => { cb.checked = false; });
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
      window.location.href = 'Index.php';
    });
  }

  // Allow direct navigation on stepper links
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
    modalTitle.textContent = card.dataset.title || card.querySelector('h3').textContent;
    modalPrice.textContent = card.dataset.price || card.querySelector('.cpu_price, .price').textContent;
    modalImg.src = card.dataset.img || card.querySelector('img').src;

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
      modalSelectBtn.textContent = card.classList.contains('selected')
        ? 'Deselect Item'
        : 'Select for Build';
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
      showExitModal();
    });
  }

  // Direct navigation on "Next" button (only when a component is selected)
  if (btnNext) {
    btnNext.addEventListener('click', (e) => {
      e.preventDefault();
      if (!selectedComponent) return;
      setTimeout(() => {
        window.location.href = 'GPU.php?comp_id=' + selectedComponent;
      }, 200);
    });
  }
});