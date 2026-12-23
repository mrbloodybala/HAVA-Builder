/* ==========================================================================
   Orders Tracking Page Script (Database Connected)
   ========================================================================== */

document.addEventListener("DOMContentLoaded", async () => {
  // 1. Entrance animation
  document.body.classList.add("page-loaded");

  // 2. Animate stepper progress bar fill smoothly
  function animateStepperFill() {
    const fillLine = document.querySelector(".stepper-line-fill");
    if (fillLine) {
      const targetWidth = fillLine.style.width || "35%";
      fillLine.style.width = "0%";
      setTimeout(() => {
        fillLine.style.width = targetWidth;
      }, 200);
    }
  }
  animateStepperFill();

  function escapeHtml(text) {
    const div = document.createElement("div");
    div.textContent = String(text ?? "");
    return div.innerHTML;
  }

  function renderOrdersFromApi(orders) {
    const root = document.getElementById("ordersDynamicRoot");
    if (!root || !Array.isArray(orders) || orders.length === 0) return;

    const latest = orders[0];
    const previous = orders.slice(1);
    const isPaidOnline = String(latest.payment_method || "").toLowerCase() !== "cash";
    const invoiceHref = `Checkout.php?package_id=${encodeURIComponent(latest.package_id)}&bill_no=${encodeURIComponent(latest.bill_no)}`;
    const buildHref = `Selected Products.php?package_id=${encodeURIComponent(latest.package_id)}`;

    let html = `
      <section class="active-order-panel">
        <div class="order-meta-head">
          <div>
            <span class="meta-label">BILL / ORDER ID</span>
            <h3 class="order-code">#${escapeHtml(latest.bill_no)}</h3>
          </div>
          <div>
            <span class="meta-label">PLACED ON</span>
            <p class="meta-val">${escapeHtml(latest.placed_date)}</p>
          </div>
          <div>
            <span class="meta-label">ESTIMATED DELIVERY</span>
            <p class="meta-val highlight-val">${escapeHtml(latest.estimated_date)}</p>
          </div>
          <div>
            <span class="status-badge pulse-badge">
              <span class="live-dot"></span>
              ${escapeHtml(latest.payment_status)} · ${escapeHtml(latest.payment_method)}
            </span>
          </div>
        </div>

        <div class="stepper-wrapper">
          <div class="stepper-line-track">
            <div class="stepper-line-fill" style="width: 35%;"></div>
          </div>

          <div class="step-point completed">
            <div class="step-circle"><i class="fa-solid fa-check"></i></div>
            <span class="step-label">Order Confirmed</span>
            <small class="step-time">${escapeHtml(latest.placed_time)}</small>
          </div>

          <div class="step-point active">
            <div class="step-circle"><i class="fa-solid fa-screwdriver-wrench"></i></div>
            <span class="step-label">Assembly &amp; Stress Test</span>
            <small class="step-time">In Progress</small>
          </div>

          <div class="step-point">
            <div class="step-circle"><i class="fa-solid fa-truck-fast"></i></div>
            <span class="step-label">Dispatched (Air Priority)</span>
            <small class="step-time">Pending</small>
          </div>

          <div class="step-point">
            <div class="step-circle"><i class="fa-solid fa-house-chimney"></i></div>
            <span class="step-label">Delivered &amp; Set up</span>
            <small class="step-time">Expected by ${escapeHtml(latest.estimated_short)}</small>
          </div>
        </div>

        <div class="order-details-grid">
          <div class="rig-card">
            <div class="rig-thumb">
              <img src="${escapeHtml(latest.package_img)}" alt="${escapeHtml(latest.package_name)}" onerror="this.onerror=null;this.src='src/Images/Packages/gaming-pc.png';">
            </div>
            <div class="rig-info">
              <h4>${escapeHtml(latest.package_name)}</h4>
              <p class="rig-specs">${escapeHtml(latest.specs_summary)}</p>
              <div class="rig-price-row">
                <div class="rig-price-tag">${escapeHtml(latest.total_price_formatted)}</div>
                <div class="rig-action-btns">
                  ${latest.package_id > 0 ? `<a href="${buildHref}" class="btn-invoice"><i class="fa-solid fa-microchip"></i> View Build</a>` : ""}
                  ${isPaidOnline ? `<a href="${invoiceHref}" class="btn-invoice btn-invoice-accent"><i class="fa-solid fa-file-arrow-down"></i> Bill / Invoice</a>` : ""}
                </div>
              </div>
            </div>
          </div>

          <div class="shipping-summary-card">
            <h5><i class="fa-solid fa-location-dot"></i> Delivery Address</h5>
            <p class="addr-name">${escapeHtml(latest.customer_name)} (@${escapeHtml(latest.username)})</p>
            <p class="addr-text">${escapeHtml(latest.delivery_address)}</p>

            <div class="tracking-courier-box">
              <div>
                <span class="meta-label">LOGISTICS PARTNER</span>
                <p class="meta-val">BlueDart Air Priority Express</p>
              </div>
              <div>
                <span class="meta-label">WAYBILL NO.</span>
                <p class="meta-val tracking-code">${escapeHtml(latest.waybill_no)}</p>
              </div>
            </div>
          </div>
        </div>
      </section>
    `;

    if (previous.length > 0) {
      html += `
        <section class="past-orders-section">
          <h3 class="section-heading"><i class="fa-solid fa-clock-rotate-left"></i> Order History</h3>
          <div class="past-orders-list">
            ${previous
              .map((ord) => {
                const paidOnline = String(ord.payment_method || "").toLowerCase() !== "cash";
                const ordInv = `Checkout.php?package_id=${encodeURIComponent(ord.package_id)}&bill_no=${encodeURIComponent(ord.bill_no)}`;
                const ordBld = `Selected Products.php?package_id=${encodeURIComponent(ord.package_id)}`;
                return `
                  <div class="past-order-row">
                    <div class="past-thumb">
                      <img src="${escapeHtml(ord.package_img)}" alt="${escapeHtml(ord.package_name)}" onerror="this.onerror=null;this.src='src/Images/Packages/gaming-pc.png';">
                    </div>
                    <div class="past-meta">
                      <h5>${escapeHtml(ord.package_name)}</h5>
                      <small>Bill #${escapeHtml(ord.bill_no)} · Ordered on ${escapeHtml(ord.placed_date)} · ${escapeHtml(ord.payment_method)}</small>
                    </div>
                    <div class="past-price">${escapeHtml(ord.total_price_formatted)}</div>
                    <div class="past-badge ${paidOnline ? "status-delivered" : "status-cod"}">${escapeHtml(ord.payment_status)}</div>
                    <div class="past-row-actions">
                      ${ord.package_id > 0 ? `<a href="${ordBld}" class="btn-invoice"><i class="fa-solid fa-eye"></i> View</a>` : ""}
                      ${paidOnline ? `<a href="${ordInv}" class="btn-invoice btn-invoice-accent"><i class="fa-solid fa-file-arrow-down"></i> Invoice</a>` : ""}
                    </div>
                  </div>
                `;
              })
              .join("")}
          </div>
        </section>
      `;
    }

    root.innerHTML = html;
    animateStepperFill();
  }

  // 3. Fallback: If PHP session didn't match, sync via auth_api.php and fetch orders
  if (document.body.dataset.hasOrders !== "1") {
    try {
      const authRes = await fetch("auth_api.php?action=check_session", { cache: "no-store" });
      const authData = await authRes.json();
      if (authData && authData.logged_in && authData.user && authData.user.username) {
        const ordRes = await fetch(
          `My Orders.php?action=get_orders&username=${encodeURIComponent(authData.user.username)}`,
          { cache: "no-store" }
        );
        const ordData = await ordRes.json();
        if (ordData && ordData.success && Array.isArray(ordData.orders) && ordData.orders.length > 0) {
          renderOrdersFromApi(ordData.orders);
        }
      }
    } catch (e) {
      console.warn("Could not load orders via fallback:", e);
    }
  }
});