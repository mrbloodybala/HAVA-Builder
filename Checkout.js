document.addEventListener('DOMContentLoaded', () => {
  const BUILD_STORAGE_KEY = 'hava_pc_build';
  const SLOT_CONFIG = [
    { key: 'cpu',         label: 'CPU',          hasQty: false },
    { key: 'gpu',         label: 'GPU',          hasQty: false },
    { key: 'motherboard', label: 'Motherboard',  hasQty: false },
    { key: 'ram',         label: 'RAM',          hasQty: false },
    { key: 'ssd',         label: 'SSD',          hasQty: true  },
    { key: 'hdd',         label: 'HDD',          hasQty: true  },
    { key: 'cpucooler',   label: 'CPU Cooler',   hasQty: false },
    { key: 'psu',         label: 'PSU',          hasQty: false },
    { key: 'cabinet',     label: 'Cabinet',      hasQty: false },
    { key: 'cabinetfans', label: 'Cabinet Fans', hasQty: true  },
  ];

  const billingSheet = document.getElementById('billingSheet');
  const billUsernameEl = document.getElementById('billUsername');
  const billAddressEl = document.getElementById('billAddress');
  const billPkgNameWrap = document.getElementById('billPkgNameWrap');
  const billPackageNameEl = document.getElementById('billPackageName');
  const billTableBody = document.getElementById('billTableBody');
  const billTotalPriceEl = document.getElementById('billTotalPrice');
  const billNoLine = document.getElementById('billNoLine');
  const billNoValue = document.getElementById('billNoValue');
  const billPaymentBadge = document.getElementById('billPaymentBadge');
  const paymentNotice = document.getElementById('paymentNotice');

  const btnPay = document.getElementById('btnPay');
  const paymentOptionsBox = document.getElementById('paymentOptionsBox');
  const paymentOptionBtns = document.querySelectorAll('.payment-option-btn');

  const serverData = window.BILL_SERVER_DATA || {};
  const billState = {
    package_id: Number(serverData.package_id || 0),
    package_name: serverData.package_name || '',
    username: serverData.username || '',
    address: serverData.address || '',
    address_label: serverData.address_label || '',
    items: Array.isArray(serverData.items) ? serverData.items : [],
    total_price: Number(serverData.total_price || 0),
  };

  function formatINR(num) {
    return '₹' + Math.max(0, Number(num || 0)).toLocaleString('en-IN');
  }

  function escapeHtml(text) {
    const div = document.createElement('div');
    div.textContent = String(text ?? '');
    return div.innerHTML;
  }

  function showNotice(message, type = 'success') {
    if (!paymentNotice) return;
    const icon =
      type === 'success'
        ? 'fa-circle-check'
        : type === 'info'
        ? 'fa-circle-info'
        : 'fa-circle-exclamation';
    paymentNotice.className = `payment-notice no-print ${type}`;
    paymentNotice.innerHTML = `<i class="fa-solid ${icon}"></i> <span>${escapeHtml(message)}</span>`;
    paymentNotice.style.display = 'flex';
  }

  function renderItemsTable() {
    if (!billTableBody) return;
    const minRows = 10;
    const totalRows = Math.max(minRows, billState.items.length);
    billTableBody.innerHTML = '';

    for (let i = 0; i < totalRows; i++) {
      const item = billState.items[i] || null;
      const tr = document.createElement('tr');
      if (item) {
        tr.innerHTML = `
          <td class="col-sno">${i + 1}</td>
          <td class="col-name">
            <span class="item-cat-tag">${escapeHtml(item.category)}</span>
            ${escapeHtml(item.name)}
          </td>
          <td class="col-qty">${Number(item.qty || 1)}</td>
          <td class="col-price">${formatINR(item.price)}</td>
        `;
      } else {
        tr.innerHTML = `
          <td class="col-sno">&nbsp;</td>
          <td class="col-name">&nbsp;</td>
          <td class="col-qty">&nbsp;</td>
          <td class="col-price">&nbsp;</td>
        `;
      }
      billTableBody.appendChild(tr);
    }

    if (billTotalPriceEl) {
      billTotalPriceEl.textContent = formatINR(billState.total_price);
    }
  }

  // Fallback: load selected products from localStorage if opened without a DB package_id
  if (billState.items.length === 0) {
    try {
      const savedBuild = JSON.parse(localStorage.getItem(BUILD_STORAGE_KEY));
      if (savedBuild && typeof savedBuild === 'object') {
        let sum = 0;
        const fallbackItems = [];

        SLOT_CONFIG.forEach((slot) => {
          const entry = savedBuild[slot.key];
          if (entry && entry.id && entry.name) {
            const qty = slot.hasQty ? Math.max(1, Number(entry.qty || 1)) : 1;
            const unit = Math.max(0, Number(entry.numeric_price || 0));
            const lineTotal = unit * qty;
            fallbackItems.push({
              category: slot.label,
              name: entry.name,
              qty,
              price: lineTotal,
            });
            sum += lineTotal;
          }
        });

        if (fallbackItems.length > 0) {
          billState.items = fallbackItems;
          billState.total_price = sum;
          if (!billState.package_name && savedBuild.package_name) {
            billState.package_name = savedBuild.package_name;
            if (billPackageNameEl) billPackageNameEl.textContent = billState.package_name;
            if (billPkgNameWrap) billPkgNameWrap.style.display = '';
          }
          renderItemsTable();
        }
      }
    } catch {
      // Ignore localStorage parse errors
    }
  }

  // Sync latest logged-in user & delivery address from auth_api.php if missing
  async function syncLoggedInUser() {
    if (billState.username && billState.address) return;
    try {
      const res = await fetch('auth_api.php?action=check_session', { cache: 'no-store' });
      const data = await res.json();
      if (data && data.logged_in && data.user) {
        if (!billState.username && data.user.username) {
          billState.username = data.user.username;
          if (billUsernameEl) billUsernameEl.textContent = billState.username;
        }
        if (!billState.address && data.user.address) {
          billState.address = data.user.address;
          billState.address_label = data.user.address_label || '';
          const formattedAddr = billState.address_label
            ? `[${billState.address_label}] ${billState.address}`
            : billState.address;
          if (billAddressEl) billAddressEl.textContent = formattedAddr;
        }
      }
    } catch {
      // Keep server-rendered defaults
    }
  }
  syncLoggedInUser();

  // Toggle Payment Options Box on Pay Button Click
  if (btnPay && paymentOptionsBox) {
    btnPay.addEventListener('click', () => {
      const isOpen = paymentOptionsBox.classList.toggle('open');
      btnPay.classList.toggle('open', isOpen);
      btnPay.setAttribute('aria-expanded', String(isOpen));
      paymentOptionsBox.setAttribute('aria-hidden', String(!isOpen));
    });
  }

  // Generate & Download Full A4 Billing.pdf (ONLY for Gpay and Credit Card)
  async function downloadBillingPdf() {
    if (!billingSheet) return;

    if (typeof window.html2pdf === 'undefined') {
      window.print();
      return;
    }

    const prevScrollX = window.scrollX;
    const prevScrollY = window.scrollY;
    const A4_WIDTH_PX = 794;       // 210mm at 96 DPI
    const A4_MAX_HEIGHT_PX = 1118; // ~295.8mm (fits strictly on 1 A4 sheet)

    // Scroll to top so html2canvas never clips the lower rows
    window.scrollTo(0, 0);

    // Clone the sheet into a dedicated top-left A4 export wrapper
    const exportStage = document.createElement('div');
    exportStage.className = 'pdf-export-stage';

    const clone = billingSheet.cloneNode(true);
    clone.removeAttribute('id');
    clone.classList.add('pdf-export-mode');

    // Remove interactive/non-print controls from the PDF clone
    clone.querySelectorAll('.no-print, [data-html2canvas-ignore="true"]').forEach((el) => el.remove());

    exportStage.appendChild(clone);
    document.body.appendChild(exportStage);

    // Wait for layout calculation
    await new Promise((resolve) =>
      requestAnimationFrame(() => requestAnimationFrame(resolve))
    );

    // Apply tighter spacing if long component names exceed 1 A4 page height
    if (clone.scrollHeight > A4_MAX_HEIGHT_PX) {
      clone.classList.add('pdf-compact');
      await new Promise((resolve) => requestAnimationFrame(resolve));
    }

    const captureHeight = Math.max(1100, Math.ceil(clone.scrollHeight));

    const options = {
      margin: 0,
      filename: 'Billing.pdf',
      image: { type: 'jpeg', quality: 0.98 },
      html2canvas: {
        scale: 2,
        useCORS: true,
        backgroundColor: '#ffffff',
        scrollX: 0,
        scrollY: 0,
        x: 0,
        y: 0,
        width: A4_WIDTH_PX,
        height: captureHeight,
        windowWidth: A4_WIDTH_PX,
        windowHeight: captureHeight,
      },
      jsPDF: {
        unit: 'mm',
        format: 'a4',
        orientation: 'portrait',
      },
      pagebreak: { mode: ['avoid-all', 'css', 'legacy'] },
    };

    try {
      await window.html2pdf().set(options).from(clone).save();
    } finally {
      exportStage.remove();
      window.scrollTo(prevScrollX, prevScrollY);
    }
  }

  // Handle Payment Option Selection (Cash vs Gpay / Credit Card)
  let isProcessing = false;

  paymentOptionBtns.forEach((btn) => {
    btn.addEventListener('click', async () => {
      if (isProcessing) return;
      const method = btn.dataset.method || '';
      if (!method) return;

      if (billState.items.length === 0 || billState.total_price <= 0) {
        showNotice('No selected products found to bill.', 'error');
        return;
      }

      isProcessing = true;
      paymentOptionBtns.forEach((b) => b.classList.remove('selected'));
      btn.classList.add('selected');

      const fullAddress = billState.address
        ? (billState.address_label ? `[${billState.address_label}] ${billState.address}` : billState.address)
        : (billAddressEl ? billAddressEl.textContent.trim() : '');

      const specsSummary = billState.items
        .map((it) => (it.qty > 1 ? `${it.name} (×${it.qty})` : it.name))
        .join(' · ');

      let cabinetImg = 'src/Images/Packages/gaming-pc.png';
      try {
        const localBuild = JSON.parse(localStorage.getItem(BUILD_STORAGE_KEY));
        if (localBuild && localBuild.cabinet && localBuild.cabinet.img) {
          cabinetImg = localBuild.cabinet.img;
        }
      } catch {
        // Use default image
      }

      let billNo = `HAVA-${Date.now().toString().slice(-6)}`;

      try {
        const res = await fetch('Checkout.php?action=confirm_payment', {
          method: 'POST',
          headers: { 'Content-Type': 'application/json' },
          body: JSON.stringify({
            package_id: billState.package_id,
            package_name: billState.package_name || 'Custom PC Build',
            package_img: cabinetImg,
            specs_summary: specsSummary,
            username: billState.username || (billUsernameEl ? billUsernameEl.textContent.trim() : 'guest'),
            address: fullAddress,
            payment_method: method,
            total_price: billState.total_price,
          }),
        });
        const data = await res.json();
        if (data && data.bill_no) {
          billNo = data.bill_no;
        }
      } catch {
        // Proceed with client-side bill number if endpoint is unreachable
      }

      if (billNoLine && billNoValue) {
        billNoValue.textContent = billNo;
        billNoLine.style.display = 'block';
      }

      if (billPaymentBadge) {
        if (method === 'Cash') {
          billPaymentBadge.className = 'bill-payment-badge cash';
          billPaymentBadge.innerHTML = `<i class="fa-solid fa-money-bill-wave"></i> Cash (Pay on Delivery)`;
        } else {
          billPaymentBadge.className = 'bill-payment-badge paid';
          billPaymentBadge.innerHTML = `<i class="fa-solid fa-circle-check"></i> Paid via ${escapeHtml(method)}`;
        }
        billPaymentBadge.style.display = 'inline-flex';
      }

      // Cash -> Add to My Orders (No PDF) | Gpay or Credit Card -> Download Billing.pdf & Add to My Orders
      if (method === 'Cash') {
        showNotice('Order confirmed with Cash and added to My Orders! Redirecting...', 'info');
        setTimeout(() => {
          window.location.href = 'My Orders.php';
        }, 1400);
      } else {
        showNotice(`Payment confirmed via ${method}! Downloading Billing.pdf...`, 'success');
        await downloadBillingPdf();
        showNotice('Billing.pdf downloaded! Package added to My Orders. Redirecting...', 'success');
        setTimeout(() => {
          window.location.href = 'My Orders.php';
        }, 1200);
      }

      isProcessing = false;
    });
  });
});