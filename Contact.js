/* ==========================================================================
   HAVA Builders — Contact Page Controller
   ========================================================================== */

document.addEventListener("DOMContentLoaded", () => {
  // 1. Page reveal transition
  document.body.classList.add("page-loaded");

  // 2. Pre-fill name and email if available in localStorage
  const savedProfile = JSON.parse(localStorage.getItem("havr_user_profile"));
  if (savedProfile) {
    const nameInput = document.getElementById("contactName");
    const emailInput = document.getElementById("contactEmail");

    if (nameInput && savedProfile.name) {
      nameInput.value = savedProfile.name;
    }
    if (emailInput && savedProfile.email) {
      emailInput.value = savedProfile.email;
    }
  }
});

// Handle contact ticket submission without page reload or intrusive alerts
function handleContactSubmit(event) {
  event.preventDefault();

  const btn = document.getElementById("submitTicketBtn");
  const feedback = document.getElementById("contactFeedback");

  const ticketData = {
    id: "TKT-" + Date.now().toString().slice(-6),
    name: document.getElementById("contactName").value.trim(),
    phone: document.getElementById("contactPhone").value.trim(),
    email: document.getElementById("contactEmail").value.trim(),
    subject: document.getElementById("contactSubject").value,
    message: document.getElementById("contactMessage").value.trim(),
    date: new Date().toISOString()
  };

  // Temporarily disable button and show sending feedback
  btn.disabled = true;
  btn.innerHTML = `<i class="fa-solid fa-spinner fa-spin"></i> Transmitting...`;

  setTimeout(() => {
    // Save to user inquiry history in localStorage
    const inquiries = JSON.parse(localStorage.getItem("havr_support_tickets")) || [];
    inquiries.unshift(ticketData);
    localStorage.setItem("havr_support_tickets", JSON.stringify(inquiries));

    // Reset form fields
    document.getElementById("contactForm").reset();

    // Show confirmation banner
    feedback.style.display = "flex";
    feedback.innerHTML = `<i class="fa-solid fa-circle-check"></i> Uplink established. Ticket <b>#${ticketData.id}</b> logged successfully!`;

    // Re-enable submit button
    btn.disabled = false;
    btn.innerHTML = `<i class="fa-solid fa-paper-plane"></i> Transmit Request`;

    // Auto-hide feedback notice after 6 seconds
    setTimeout(() => {
      feedback.style.display = "none";
    }, 6000);
  }, 700);
}