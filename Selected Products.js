document.addEventListener('DOMContentLoaded', () => {
  const BUILD_STORAGE_KEY = 'hava_pc_build';
  const SLOT_KEYS = [
    'cpu', 'gpu', 'motherboard', 'ram', 'ssd',
    'hdd', 'cpucooler', 'psu', 'cabinet', 'cabinetfans'
  ];

  const packageNameInput = document.getElementById('packageNameInput');
  const grandTotalEl = document.getElementById('grandTotalPrice');
  const statusToast = document.getElementById('statusToast');
  const btnExit = document.getElementById('btnExit');
  const btnBack = document.getElementById('btnBack');
  const btnSavePackage = document.getElementById('btnSavePackage');
  const saveBookmarkIcon = document.getElementById('saveBookmarkIcon');
  const btnBuyNow = document.getElementById('btnBuyNow');

  // Exit Modal
  const exitModal = document.getElementById('exitModal');
  const exitModalCloseBtn = document.getElementById('exitModalCloseBtn');
  const exitYesBtn = document.getElementById('exitYesBtn');
  const exitNoBtn = document.getElementById('exitNoBtn');

  let savedPackageId = 0;
  let resolvedUsername = (document.body.dataset.username || '').trim();

  // Ensure logged-in username is synced with auth_api.php session
  async function syncSessionUsername() {
    if (resolvedUsername) return resolvedUsername;
    try {
      const res = await fetch('auth_api.php?action=check_session', { cache: 'no-store' });
      const data = await res.json();
      if (data && data.logged_in && data.user && data.user.username) {
        resolvedUsername = String(data.user.username).trim();
        document.body.dataset.username = resolvedUsername;
      }
    } catch {
      // Fall back to server session or guest
    }
    return resolvedUsername;
  }
  syncSessionUsername();

  function formatINR(num) {
    return '₹' + Math.max(0, Number(num || 0)).toLocaleString('en-IN');
  }

  function loadBuildState() {
    try {
      const parsed = JSON.parse(localStorage.getItem(BUILD_STORAGE_KEY));
      return parsed && typeof parsed === 'object' ? parsed : {};
    } catch {
      return {};
    }
  }

  function saveBuildState(state) {
    localStorage.setItem(BUILD_STORAGE_KEY, JSON.stringify(state));
  }

  let buildState = loadBuildState();

  // If opened from Index.php Saved Popup (?package_id=...), load that saved package from DB
  if (window.LOADED_SAVED_PACKAGE && window.LOADED_SAVED_PACKAGE.id) {
    const pkg = window.LOADED_SAVED_PACKAGE;
    savedPackageId = Number(pkg.id);
    buildState = { package_name: pkg.package_name || '' };

    SLOT_KEYS.forEach((key) => {
      if (pkg[key] && pkg[key].id) {
        buildState[key] = pkg[key];
      }
    });

    saveBuildState(buildState);

    if (btnSavePackage) btnSavePackage.classList.add('saved');
    if (saveBookmarkIcon) {
      saveBookmarkIcon.classList.remove('fa-regular');
      saveBookmarkIcon.classList.add('fa-solid');
    }
  } else if (!buildState.cabinetfans && window.URL_FALLBACK_FAN && window.URL_FALLBACK_FAN.id) {
    buildState.cabinetfans = window.URL_FALLBACK_FAN;
    saveBuildState(buildState);
  }

  function showToast(message, type = 'success') {
    if (!statusToast) return;
    statusToast.className = `status-toast show ${type}`;
    statusToast.innerHTML =
      type === 'success'
        ? `<i class="fa-solid fa-circle-check"></i> ${message}`
        : `<i class="fa-solid fa-circle-exclamation"></i> ${message}`;
  }

  function calculateGrandTotal() {
    let total = 0;
    SLOT_KEYS.forEach((key) => {
      const item = buildState[key];
      if (!item || !item.id) return;
      const unit = Number(item.numeric_price || 0);
      const qty = ['ssd', 'hdd', 'cabinetfans'].includes(key)
        ? Math.max(1, Number(item.qty || 1))
        : 1;
      total += unit * qty;
    });
    return total;
  }

  function renderAllSlots() {
    document.querySelectorAll('.comp-slot-card').forEach((card) => {
      const key = card.dataset.slot;
      const hasQty = card.dataset.hasQty === '1';
      const maxQty = Number(card.dataset.maxQty || 1);
      const item = buildState[key];

      const imgEl = card.querySelector('.slot-img');
      const emptyBox = card.querySelector('.slot-empty-icon');
      const titleEl = card.querySelector('.slot-title');
      const priceEl = card.querySelector('.slot-price');
      const unitNoteEl = card.querySelector('.slot-unit-note');
      const qtyValEl = card.querySelector('.qty-val');

      if (item && item.id) {
        card.classList.add('filled');

        if (imgEl && item.img) {
          imgEl.onerror = () => {
            imgEl.onerror = null;
            if (item.fallback_img) {
              imgEl.src = item.fallback_img;
            } else {
              imgEl.style.display = 'none';
              if (emptyBox) emptyBox.style.display = 'flex';
            }
          };
          imgEl.src = item.img;
          imgEl.style.display = 'block';
          if (emptyBox) emptyBox.style.display = 'none';
        } else {
          if (imgEl) imgEl.style.display = 'none';
          if (emptyBox) emptyBox.style.display = 'flex';
        }

        if (titleEl) titleEl.textContent = item.name || key.toUpperCase();

        const unitPrice = Number(item.numeric_price || 0);
        const qty = hasQty ? Math.min(maxQty, Math.max(1, Number(item.qty || 1))) : 1;
        item.qty = qty;

        if (priceEl) priceEl.textContent = formatINR(unitPrice * qty);
        if (unitNoteEl) {
          unitNoteEl.textContent = qty > 1 ? `(${formatINR(unitPrice)} × ${qty})` : '';
        }

        if (hasQty && qtyValEl) {
          qtyValEl.textContent = String(qty);
        }
      } else {
        card.classList.remove('filled');
        if (imgEl) {
          imgEl.removeAttribute('src');
          imgEl.style.display = 'none';
        }
        if (emptyBox) emptyBox.style.display = 'flex';
        if (titleEl) titleEl.textContent = 'Not Selected';
        if (priceEl) priceEl.textContent = '₹0';
        if (unitNoteEl) unitNoteEl.textContent = '';

        if (hasQty && qtyValEl) {
          qtyValEl.textContent = '0';
        }
      }
    });

    if (grandTotalEl) {
      grandTotalEl.textContent = formatINR(calculateGrandTotal());
    }
  }

  if (packageNameInput) {
    if (buildState.package_name) {
      packageNameInput.value = buildState.package_name;
    }
    packageNameInput.addEventListener('input', () => {
      packageNameInput.classList.remove('input-error');
      buildState.package_name = packageNameInput.value;
      saveBuildState(buildState);
    });
  }

  async function savePackageToDatabase() {
    const pkgName = packageNameInput ? packageNameInput.value.trim() : '';
    if (!pkgName) {
      if (packageNameInput) {
        packageNameInput.classList.add('input-error');
        packageNameInput.focus();
      }
      showToast('Please enter a Package Name first.', 'error');
      return null;
    }

    const total = calculateGrandTotal();
    if (total <= 0) {
      showToast('Please select at least one component before saving.', 'error');
      return null;
    }

    await syncSessionUsername();
    const cabinetImg = buildState.cabinet && buildState.cabinet.img
      ? buildState.cabinet.img
      : 'src/Images/Packages/gaming-pc.png';

    const payload = {
      existing_package_id: savedPackageId,
      username: resolvedUsername || 'guest',
      package_name: pkgName,
      package_img: cabinetImg,
      cpu: buildState.cpu || {},
      gpu: buildState.gpu || {},
      motherboard: buildState.motherboard || {},
      ram: buildState.ram || {},
      ssd: buildState.ssd || {},
      hdd: buildState.hdd || {},
      cpucooler: buildState.cpucooler || {},
      psu: buildState.psu || {},
      cabinet: buildState.cabinet || {},
      cabinetfans: buildState.cabinetfans || {},
      total_price: total
    };

    try {
      const res = await fetch('Selected Products.php?action=save_package', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify(payload)
      });
      const data = await res.json();

      if (data.success) {
        savedPackageId = Number(data.package_id || 0);
        if (btnSavePackage) btnSavePackage.classList.add('saved');
        if (saveBookmarkIcon) {
          saveBookmarkIcon.classList.remove('fa-regular');
          saveBookmarkIcon.classList.add('fa-solid');
        }
        showToast(data.message || 'Package saved!', 'success');
        return savedPackageId;
      } else {
        showToast(data.message || 'Could not save package.', 'error');
        return null;
      }
    } catch {
      showToast('Server error. Ensure Apache & MySQL are running.', 'error');
      return null;
    }
  }

  // Save (Bookmark) Button
  if (btnSavePackage) {
    btnSavePackage.addEventListener('click', async () => {
      await savePackageToDatabase();
    });
  }

  // Buy Now Button (saves to DB first, then navigates to Checkout)
  if (btnBuyNow) {
    btnBuyNow.addEventListener('click', async () => {
      const pkgId = await savePackageToDatabase();
      if (pkgId) {
        setTimeout(() => {
          window.location.href = `Checkout.php?package_id=${pkgId}`;
        }, 300);
      }
    });
  }

  // Back Button
  if (btnBack) {
    btnBack.addEventListener('click', () => {
      window.location.href = 'Cabinet Fans.php';
    });
  }

  // Exit Modal Controls
  function openExitModal() {
    if (!exitModal) return;
    exitModal.classList.add('active');
    exitModal.setAttribute('aria-hidden', 'false');
    document.documentElement.classList.add('modal-open');
    document.body.classList.add('modal-open');
  }

  function closeExitModal() {
    if (!exitModal) return;
    exitModal.classList.remove('active');
    exitModal.setAttribute('aria-hidden', 'true');
    document.documentElement.classList.remove('modal-open');
    document.body.classList.remove('modal-open');
  }

  if (btnExit) btnExit.addEventListener('click', openExitModal);
  if (exitModalCloseBtn) exitModalCloseBtn.addEventListener('click', closeExitModal);
  if (exitNoBtn) exitNoBtn.addEventListener('click', closeExitModal);
  if (exitModal) {
    exitModal.addEventListener('click', (e) => {
      if (e.target === exitModal) closeExitModal();
    });
  }
  if (exitYesBtn) {
    exitYesBtn.addEventListener('click', () => {
      localStorage.removeItem(BUILD_STORAGE_KEY);
      window.location.href = 'Index.php';
    });
  }

  document.addEventListener('keydown', (e) => {
    if (e.key === 'Escape' && exitModal && exitModal.classList.contains('active')) {
      closeExitModal();
    }
  });

  renderAllSlots();
});