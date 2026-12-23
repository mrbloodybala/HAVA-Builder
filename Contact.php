<!DOCTYPE html>
<html lang="en">

<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <link rel="icon" type="image/x-icon" href="src/Title_Bar_Image/favicon.ico">
  <title>Contact Us — HAVA Builders</title>
  <meta name="description" content="Reach HAVA Builders for custom rig consultation, onsite warranty claims, component diagnostics, and build updates.">
  <link rel="stylesheet" href="Contact.css">
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css">
</head>

<body>

  <!-- ================= Header Bar ================= -->
  <header class="site-header">
    <div class="wrap header-inner">
      <a class="brand" href="index.php">
        <img src="src/Images/Logo/emblem-polished.png" alt="HAVR Logo" class="brand-logo" width="44" height="44">
        <span>HAVA Builders<small>CUSTOM PC'S</small></span>
      </a>

      <div class="header-nav-actions">
        <a href="index.php" class="back-home-btn">
          <i class="fa-solid fa-arrow-left"></i> Back to Home
        </a>
      </div>
    </div>
  </header>

  <!-- ================= Contact Content ================= -->
  <main class="wrap contact-main-layout">
    
    <div class="contact-title-block">
      <span class="eyebrow">Support Uplink // 24/7 Diagnostics</span>
      <h1>Get In Touch <span class="gradient">With Specialists</span></h1>
      <p>Consult with hardware engineers, schedule 3-year onsite servicing, or track custom rig shipments.</p>
    </div>

    <!-- Contact Cards Grid -->
    <section class="contact-cards-grid">
      
      <!-- Direct Calling Card -->
      <article class="contact-channel-card">
        <div class="channel-icon-wrap">
          <i class="fa-solid fa-phone-volume"></i>
        </div>
        <div class="channel-body">
          <span class="channel-tag">Direct Line</span>
          <h3>Phone Support</h3>
          <p>Instant troubleshooting with our assembly lab staff.</p>
          <a href="tel:+916374007588" class="channel-link">+91 6374007588</a>
          <small class="channel-hours"><span class="live-dot"></span> Mon - Sat: 9:00 AM - 8:30 PM</small>
        </div>
      </article>

      <!-- Email Communications Card -->
      <article class="contact-channel-card">
        <div class="channel-icon-wrap">
          <i class="fa-solid fa-envelope-open-text"></i>
        </div>
        <div class="channel-body">
          <span class="channel-tag">Written Quotations</span>
          <h3>Official Email</h3>
          <p>Send part lists, enterprise bids, and custom part inquiries.</p>
          <a href="mailto:havabuilders@gmail.com" class="channel-link">havabuilders@gmail.com</a>
          <small class="channel-hours">Guaranteed response within 4 hours</small>
        </div>
      </article>

      <!-- Headquarter Location Card -->
      <article class="contact-channel-card">
        <div class="channel-icon-wrap">
          <i class="fa-solid fa-location-crosshairs"></i>
        </div>
        <div class="channel-body">
          <span class="channel-tag">Testing Facility</span>
          <h3>Assembly Lab</h3>
          <p>Experience custom loop builds & high FPS rigs in person.</p>
          <address class="channel-address">Solinganallur 158, OMR Tech Corridor, Chennai, Tamil Nadu - 600119</address>
          <small class="channel-hours">Walk-ins welcome with prior appointment</small>
        </div>
      </article>

    </section>

    <!-- Interactive Form & Map Section -->
    <section class="inquiry-section-grid">
      
      <!-- Contact Form -->
      <div class="contact-form-card">
        <div class="form-header">
          <h3><i class="fa-solid fa-terminal"></i> Open Support Ticket</h3>
          <p>Fill out your details and a technician will contact you promptly.</p>
        </div>

        <form id="contactForm" onsubmit="handleContactSubmit(event)">
          
          <div class="form-row-2">
            <div class="form-group">
              <label for="contactName"><i class="fa-solid fa-user"></i> Full Name</label>
              <input type="text" id="contactName" class="form-control" placeholder="Your name" required>
            </div>
            <div class="form-group">
              <label for="contactPhone"><i class="fa-solid fa-mobile-screen"></i> Phone Number</label>
              <input type="tel" id="contactPhone" class="form-control" placeholder="10-digit number" required>
            </div>
          </div>

          <div class="form-row-2">
            <div class="form-group">
              <label for="contactEmail"><i class="fa-solid fa-at"></i> Email Address</label>
              <input type="email" id="contactEmail" class="form-control" placeholder="name@domain.com" required>
            </div>
            <div class="form-group">
              <label for="contactSubject"><i class="fa-solid fa-microchip"></i> Rig Concern</label>
              <select id="contactSubject" class="form-control select-control" required>
                <option value="" disabled selected>Select an inquiry topic</option>
                <option value="custom_pc">New Custom PC Consultation</option>
                <option value="order_tracking">Live Order Tracking & Dispatch</option>
                <option value="warranty">3-Year Onsite Warranty Claim</option>
                <option value="upgrade">Component Upgrade & BIOS Tuning</option>
              </select>
            </div>
          </div>

          <div class="form-group">
            <label for="contactMessage"><i class="fa-solid fa-message"></i> Build Requirements / Problem Description</label>
            <textarea id="contactMessage" class="form-control text-area-control" rows="4" placeholder="Detail your budget, games/software target, or hardware symptoms..." required></textarea>
          </div>

          <div id="contactFeedback" class="feedback-banner" style="display: none;"></div>

          <button type="submit" class="btn-submit-ticket" id="submitTicketBtn">
            <i class="fa-solid fa-paper-plane"></i> Transmit Request
          </button>
        </form>
      </div>

      <!-- Workshop Telemetry & Map Overview -->
      <div class="workshop-meta-card">
        <div class="workshop-status-bar">
          <div class="telemetry-item">
            <span class="live-dot"></span>
            <span>SYSTEM DISPATCH: ONLINE</span>
          </div>
          <span class="telemetry-badge">TAMIL NADU HUB</span>
        </div>

        <div class="map-embed-wrapper">
          <iframe 
            src="https://www.google.com/maps/embed?pb=!1m18!1m12!1m3!1d3888.750983196947!2d80.22384077579698!3d12.90098901664121!2m3!1f0!2f0!3f0!3m2!1i1024!2i768!4f13.1!3m3!1m2!1s0x3a525c76063b406b%3A0x6a2185368686d061!2sSholinganallur%2C%20Chennai%2C%20Tamil%20Nadu!5e0!3m2!1sen!2sin!4v1700000000000!5m2!1sen!2sin" 
            loading="lazy" 
            referrerpolicy="no-referrer-when-downgrade" 
            title="HAVA Builders Assembly Location">
          </iframe>
        </div>

        <!-- Social Uplinks -->
        <div class="social-links-deck">
          <a href="https://www.facebook.com/mrbloodybala" target="_blank" class="social-tile" title="Facebook">
            <i class="fa-brands fa-facebook-f"></i>
            <span>Facebook</span>
          </a>
          <a href="https://x.com/Bala_Murugan017" target="_blank" class="social-tile" title="X (Twitter)">
            <i class="fa-brands fa-x-twitter"></i>
            <span>Twitter</span>
          </a>
          <a href="https://www.instagram.com/mr_bloody_bala/" target="_blank" class="social-tile" title="Instagram">
            <i class="fa-brands fa-instagram"></i>
            <span>Instagram</span>
          </a>
        </div>
      </div>

    </section>

  </main>

  <!-- ================= Footer ================= -->
  <footer class="site-footer">
    <div class="wrap foot-bottom">
      <span>&copy; 2026 HAVR Builders. All rights reserved.</span>
      <span>Chennai Facility · High-Performance Engineering</span>
    </div>
  </footer>

  <script src="Contact.js"></script>
</body>
</html>