<!DOCTYPE html>
<html lang="en">

<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <link rel="icon" type="image/x-icon" href="src/Images/Title Icon/favicon.ico">
  <title>HAVA Builders — Custom PC Builds</title>
  <meta name="description" content="Custom-built gaming PCs and workstations with 3-year onsite support, all-India shipping, and lifetime technical support.">
  <meta property="og:title" content="HAVA Builders — Custom Gaming PCs">
  <meta property="og:description" content="Build your dream PC with expert assembly, onsite support, and all-India shipping.">
  <meta property="og:type" content="website">
  <meta name="twitter:card" content="summary_large_image">
  <link rel="stylesheet" href="Index.css?v=2">
  <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css">
</head>

<body>

  <!-- ================= AUTH MODAL (OPENS ON DEMAND) ================= -->
  <div class="modal-overlay" id="authModal" aria-modal="true" role="dialog" onclick="if (event.target === this) closeAuthModal()">
    <div class="modal-card auth-modal-card">
      <div class="modal-header modal-header-flex">
        <div>
          <h3 class="modal-title" id="authModalTitle">Welcome Back</h3>
          <p class="modal-subtitle" id="authModalSubtitle">Log in to access HAVA Builders</p>
        </div>
        <button type="button" class="modal-close-btn" onclick="closeAuthModal()" aria-label="Close Login Modal">
          <i class="fa-solid fa-xmark"></i>
        </button>
      </div>

      <div class="modal-body">
        <!-- Error Banner Container -->
        <div id="authErrorBanner" class="auth-error-banner" style="display: none;"></div>

        <!-- 1. LOGIN VIEW -->
        <div class="auth-view" id="loginView">
          <form id="loginForm" onsubmit="handleLoginSubmit(event)">
            <div class="form-group">
              <label><i class="fa-solid fa-envelope"></i> Email</label>
              <input type="email" id="loginEmail" class="form-control" placeholder="name@example.com">
            </div>

            <div class="form-group" style="margin-top: 14px;">
              <label><i class="fa-solid fa-lock"></i> Password</label>
              <div class="password-wrapper">
                <input type="password" id="loginPassword" class="form-control" placeholder="Enter password">
                <button type="button" class="btn-toggle-password" onclick="togglePasswordVisibility('loginPassword', this)">
                  <i class="fa-solid fa-eye"></i>
                </button>
              </div>
            </div>

            <div class="auth-links-row" style="margin-top: 10px;">
              <a href="#" class="forgot-link" onclick="switchAuthView('forgotView', event)">Forgot Password?</a>
            </div>

            <button type="submit" class="btn-save btn-save-full" style="margin-top: 18px;">
              <i class="fa-solid fa-right-to-bracket"></i> Login
            </button>
          </form>

          <p class="auth-switch-text">
            Don't have an account?
            <button type="button" onclick="switchAuthView('signupView', event)">Sign up</button>
          </p>
        </div>

        <!-- 2. FORGOT PASSWORD VIEW -->
        <div class="auth-view" id="forgotView" style="display: none;">
          <form id="forgotForm" onsubmit="handleForgotSubmit(event)">
            <div class="form-group">
              <label><i class="fa-solid fa-envelope"></i> Enter Email</label>
              <input type="email" id="forgotEmail" class="form-control" placeholder="Enter your registered email">
            </div>

            <div id="forgotOtpSection" style="display: none; margin-top: 14px;">
              <div class="form-group">
                <label><i class="fa-solid fa-key"></i> OTP Code</label>
                <input type="text" id="forgotOtp" class="form-control" placeholder="Enter OTP (Use 123456)">
              </div>

              <div class="form-group" style="margin-top: 14px;">
                <label><i class="fa-solid fa-lock"></i> Set New Password</label>
                <div class="password-wrapper">
                  <input type="password" id="forgotNewPassword" class="form-control" placeholder="Enter new password">
                  <button type="button" class="btn-toggle-password" onclick="togglePasswordVisibility('forgotNewPassword', this)">
                    <i class="fa-solid fa-eye"></i>
                  </button>
                </div>
              </div>
            </div>

            <button type="button" id="forgotNextBtn" class="btn-save btn-save-full" style="margin-top: 18px;" onclick="handleForgotNext()">
              Next <i class="fa-solid fa-arrow-right"></i>
            </button>
            <button type="submit" id="forgotResetBtn" class="btn-save btn-save-full" style="display: none; margin-top: 18px;">
              Set New Password
            </button>
          </form>

          <p class="auth-switch-text">
            Remember your credentials?
            <button type="button" onclick="switchAuthView('loginView', event)">Back to Login</button>
          </p>
        </div>

        <!-- 3. SIGNUP VIEW -->
        <div class="auth-view" id="signupView" style="display: none;">
          <form id="signupForm" onsubmit="handleSignupSubmit(event)">
            <!-- Profile Photo -->
            <div class="profile-avatar-wrap">
              <div class="avatar-preview-box">
                <img id="signupImagePreview" src="src/Images/Default Profile/DARK PFP.png" alt="Avatar Preview">
              </div>
              <div class="avatar-upload-action">
                <div class="avatar-btn-row">
                  <label class="btn-upload" for="signupUploadInput">
                    <i class="fa-solid fa-camera"></i> Upload Photo
                  </label>
                  <input type="file" id="signupUploadInput" accept="image/*" style="display: none;" onchange="previewSignupImage(event)">
                  <button type="button" class="btn-remove-avatar" onclick="handleRemoveSignupAvatar()">Remove</button>
                </div>
              </div>
            </div>

            <div class="form-group">
              <label><i class="fa-solid fa-id-card"></i> Name</label>
              <input type="text" id="signupName" class="form-control" placeholder="Full Name">
            </div>

            <div class="form-group" style="margin-top: 14px;">
              <label><i class="fa-solid fa-user"></i> Username</label>
              <input type="text" id="signupUsername" class="form-control" placeholder="Choose a username">
            </div>

            <div class="form-group" style="margin-top: 14px;">
              <label><i class="fa-solid fa-envelope"></i> Email</label>
              <input type="email" id="signupEmail" class="form-control" placeholder="Email address">
            </div>

            <div class="form-group" style="margin-top: 14px;">
              <label><i class="fa-solid fa-key"></i> OTP Code</label>
              <div class="input-with-btn">
                <input type="text" id="signupOtp" class="form-control" placeholder="Enter 123456">
                <button type="button" class="btn-otp" onclick="fillSignupOtp()">Get OTP</button>
              </div>
            </div>

            <div class="form-group" style="margin-top: 14px;">
              <label><i class="fa-solid fa-lock"></i> Password</label>
              <div class="password-wrapper">
                <input type="password" id="signupPassword" class="form-control" placeholder="Create password">
                <button type="button" class="btn-toggle-password" onclick="togglePasswordVisibility('signupPassword', this)">
                  <i class="fa-solid fa-eye"></i>
                </button>
              </div>
            </div>

            <div class="form-group" style="margin-top: 14px;">
              <label><i class="fa-solid fa-lock"></i> Re-enter Password</label>
              <div class="password-wrapper">
                <input type="password" id="signupRePassword" class="form-control" placeholder="Re-enter password">
                <button type="button" class="btn-toggle-password" onclick="togglePasswordVisibility('signupRePassword', this)">
                  <i class="fa-solid fa-eye"></i>
                </button>
              </div>
            </div>

            <button type="submit" class="btn-save btn-save-full" style="margin-top: 18px;">
              <i class="fa-solid fa-user-plus"></i> Sign in
            </button>
          </form>

          <p class="auth-switch-text">
            Already have an account?
            <button type="button" onclick="switchAuthView('loginView', event)">Login</button>
          </p>
        </div>
      </div>
    </div>
  </div>

  <!-- ================= Header Bar ================= -->
  <header class="site-header">
    <div class="wrap header-inner">

      <!-- Brand Logo -->
      <a class="brand" href="#">
        <img src="src/Images/Logo/emblem-polished.png" alt="HAVA Builders Logo" class="brand-logo" width="44" height="44">
        <span>HAVA Builders<small>CUSTOM PCs</small></span>
      </a>

      <!-- PC Hardware Telemetry Banner -->
      <div class="pc-telemetry-banner" aria-label="System Performance Monitor">
        <div class="fan-housing" aria-hidden="true">
          <svg class="pc-fan-rotor" viewBox="0 0 100 100" fill="none" stroke="currentColor">
            <circle cx="50" cy="50" r="46" stroke-width="2.5" stroke-dasharray="4 6" opacity="0.35"/>
            <circle cx="50" cy="50" r="16" fill="currentColor" opacity="0.8"/>
            <path d="M50 34 C42 20 28 24 24 38 C32 44 44 42 50 34Z" fill="currentColor" opacity="0.85"/>
            <path d="M66 50 C80 42 76 28 62 24 C56 32 58 44 66 50Z" fill="currentColor" opacity="0.85"/>
            <path d="M50 66 C58 80 72 76 76 62 C68 56 56 58 50 66Z" fill="currentColor" opacity="0.85"/>
            <path d="M34 50 C20 58 24 72 38 76 C44 68 42 56 34 50Z" fill="currentColor" opacity="0.85"/>
          </svg>
        </div>
        <div class="telemetry-info">
          <div class="telemetry-header">
            <span class="live-dot"></span>
            <span class="telemetry-title">RIG TUNER // ACTIVE BENCHMARK</span>
            <span class="telemetry-status">STABLE</span>
          </div>
          <div class="telemetry-meters">
            <div class="meter-bar">
              <span class="meter-tag">GPU</span>
              <div class="bar-track"><div class="bar-fill bar-gpu"></div></div>
            </div>
            <div class="meter-bar">
              <span class="meter-tag">CPU</span>
              <div class="bar-track"><div class="bar-fill bar-cpu"></div></div>
            </div>
            <div class="meter-bar">
              <span class="meter-tag">ARGB</span>
              <div class="bar-track"><div class="bar-fill bar-argb"></div></div>
            </div>
          </div>
        </div>
      </div>

      <!-- Saved Items Action -->
      <div class="icon-actions">
        <button class="fav-btn icon-btn" id="savedItemsBtn" aria-label="View Saved Items" type="button" onclick="openSavedModal(event)">
          <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
            <path d="M19 21l-7-5-7 5V5a2 2 0 0 1 2-2h10a2 2 0 0 1 2 2z"/>
          </svg>
          <span class="fav-count-badge" id="savedCountBadge" style="display: none;">0</span>
        </button>
      </div>

      <!-- Account Dropdown -->
      <div class="account-dropdown-wrapper">
        <button class="icon-btn account-trigger-btn" id="accountTriggerBtn" aria-label="Account Settings" type="button">
          <img id="navUserAvatar" class="nav-avatar" src="" alt="User Avatar" style="display: none;">
          <svg id="navDefaultUserIcon" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round">
            <circle cx="12" cy="9" r="3.4"/>
            <path d="M5.5 20a6.5 6.5 0 0 1 13 0"/>
            <circle cx="12" cy="12" r="9.2"/>
          </svg>
        </button>
        <ul class="account-dropdown-menu">
          <!-- Guest-only Login Option -->
          <li class="guest-only-item">
            <a href="#" class="dropdown-login-link" onclick="openAuthModal('loginView', event)">
              <i class="fa-solid fa-right-to-bracket"></i> Login
            </a>
          </li>
          <li class="dropdown-divider guest-only-item"></li>

          <!-- Logged-in Account Options -->
          <li class="auth-only-item" style="display: none;">
            <a href="#" id="editProfileMenuLink" onclick="openProfileModal(event)"><i class="fa-solid fa-user"></i> Profile</a>
          </li>
          <li class="auth-only-item" style="display: none;">
            <a href="#" id="editAddressMenuLink" onclick="openAddressModal(event)"><i class="fa-solid fa-location-dot"></i> Edit Address</a>
          </li>
          <li class="auth-only-item" style="display: none;">
            <a href="My Orders.php" onclick="handleProtectedNav(event, 'My Orders.php', 'Log in to view your orders')"><i class="fa-solid fa-box"></i> My Orders</a>
          </li>

          <!-- Public Links -->
          <li><a href="Contact.php"><i class="fa-solid fa-headset"></i> Contact Us</a></li>
          <li><a href="https://mrbloodybala.github.io/portfolio/"><i class="fa-solid fa-user"></i> Creator</a></li>

          <li class="dropdown-divider auth-only-item" style="display: none;"></li>
          <li class="auth-only-item" style="display: none;">
            <a href="Index.php" class="dropdown-logout-link" onclick="handleProfileLogout(event)">
              <i class="fa-solid fa-right-from-bracket"></i> Logout
            </a>
          </li>
        </ul>
      </div>

    </div>
  </header>

  <!-- ================= SAVED ITEMS MODAL ================= -->
  <div class="modal-overlay" id="savedModal" aria-modal="true" role="dialog" onclick="if (event.target === this) closeSavedModal()">
    <div class="modal-card saved-modal-card">
      <div class="modal-header modal-header-flex">
        <div>
          <h3 class="modal-title">Saved Builds</h3>
          <p class="modal-subtitle" id="savedModalSubtitle">Your bookmarked PC packages</p>
        </div>
        <button type="button" class="modal-close-btn" onclick="closeSavedModal()" aria-label="Close Saved Items Modal">
          <i class="fa-solid fa-xmark"></i>
        </button>
      </div>

      <div class="modal-body">
        <div id="savedItemsContainer" class="saved-items-list"></div>
      </div>

      <div class="saved-modal-footer" id="savedModalFooter" style="display: none;">
        <button type="button" class="btn-clear-saved" onclick="clearAllSavedItems()">
          <i class="fa-solid fa-trash-can"></i> Clear All
        </button>
      </div>
    </div>
  </div>

  <!-- ================= EDIT PROFILE MODAL ================= -->
  <div class="modal-overlay" id="editProfileModal" aria-modal="true" role="dialog" onclick="if (event.target === this) closeProfileModal()">
    <div class="modal-card auth-modal-card">
      <div class="modal-header modal-header-flex">
        <div>
          <h3 class="modal-title">My Profile</h3>
          <p class="modal-subtitle" id="profileModalSubtitle">View and update your account details</p>
        </div>
        <button type="button" class="modal-close-btn" onclick="closeProfileModal()" aria-label="Close Profile Modal">
          <i class="fa-solid fa-xmark"></i>
        </button>
      </div>

      <div class="modal-body">
        <!-- Error & Success Banners -->
        <div id="profileErrorBanner" class="auth-error-banner" style="display: none;"></div>
        <div id="profileSuccessBanner" class="auth-success-banner" style="display: none;"></div>

        <form id="profileUpdateForm" onsubmit="handleProfileUpdateSubmit(event)">
          <!-- Profile Photo -->
          <div class="profile-avatar-wrap">
            <div class="avatar-preview-box">
              <img id="profileImagePreview" src="src/Images/Default Profile/DARK PFP.png" alt="Profile Avatar">
            </div>
            <div class="avatar-upload-action">
              <div class="avatar-btn-row">
                <label class="btn-upload" for="profileUploadInput">
                  <i class="fa-solid fa-camera"></i> Change Photo
                </label>
                <input type="file" id="profileUploadInput" accept="image/*" style="display: none;" onchange="previewProfileImage(event)">
                <input type="hidden" id="removeProfileAvatarFlag" value="0">
                <button type="button" class="btn-remove-avatar" onclick="handleRemoveProfileAvatar()">Remove</button>
              </div>
            </div>
          </div>

          <!-- Username (Read-only display) -->
          <div class="form-group">
            <label><i class="fa-solid fa-user"></i> Username</label>
            <input type="text" id="profileUsername" class="form-control" readonly style="opacity: 0.6; cursor: not-allowed;">
          </div>

          <!-- Name -->
          <div class="form-group" style="margin-top: 14px;">
            <label><i class="fa-solid fa-id-card"></i> Name</label>
            <input type="text" id="profileName" class="form-control" placeholder="Full Name" required>
          </div>

          <!-- Email -->
          <div class="form-group" style="margin-top: 14px;">
            <label><i class="fa-solid fa-envelope"></i> Email</label>
            <input type="email" id="profileEmail" class="form-control" placeholder="Email address" oninput="checkProfileEmailChanged()" required>
          </div>

          <!-- OTP Code (Shown automatically when Email is modified) -->
          <div class="form-group" id="profileOtpGroup" style="margin-top: 14px; display: none;">
            <label><i class="fa-solid fa-key"></i> Email Update OTP</label>
            <div class="input-with-btn">
              <input type="text" id="profileOtp" class="form-control" placeholder="Enter 123456 to verify new email">
              <button type="button" class="btn-otp" onclick="fillProfileOtp()">Get OTP</button>
            </div>
          </div>

          <button type="submit" class="btn-save btn-save-full" style="margin-top: 20px;">
            <i class="fa-solid fa-floppy-disk"></i> Save Changes
          </button>
        </form>
      </div>
    </div>
  </div>

  <!-- ================= EDIT ADDRESS MODAL ================= -->
  <div class="modal-overlay" id="editAddressModal" aria-modal="true" role="dialog" onclick="if (event.target === this) closeAddressModal()">
    <div class="modal-card auth-modal-card">
      <div class="modal-header modal-header-flex">
        <div>
          <h3 class="modal-title">Edit Address</h3>
          <p class="modal-subtitle" id="addressModalSubtitle">Save or update your delivery address</p>
        </div>
        <button type="button" class="modal-close-btn" onclick="closeAddressModal()" aria-label="Close Address Modal">
          <i class="fa-solid fa-xmark"></i>
        </button>
      </div>

      <div class="modal-body">
        <!-- Error & Success Banners -->
        <div id="addressErrorBanner" class="auth-error-banner" style="display: none;"></div>
        <div id="addressSuccessBanner" class="auth-success-banner" style="display: none;"></div>

        <form id="addressUpdateForm" onsubmit="handleAddressUpdateSubmit(event)">
          <!-- Address Label Selector (Home / Work / Other) -->
          <div class="form-group">
            <label><i class="fa-solid fa-tag"></i> Address Label</label>
            <input type="hidden" id="addressLabelInput" value="Home">
            <div class="address-label-group">
              <button type="button" class="label-pill active" data-label="Home" onclick="selectAddressLabel('Home')">
                <i class="fa-solid fa-house"></i> Home
              </button>
              <button type="button" class="label-pill" data-label="Work" onclick="selectAddressLabel('Work')">
                <i class="fa-solid fa-briefcase"></i> Work
              </button>
              <button type="button" class="label-pill" data-label="Other" onclick="selectAddressLabel('Other')">
                <i class="fa-solid fa-location-dot"></i> Other
              </button>
            </div>
          </div>

          <!-- Full Address Input -->
          <div class="form-group" style="margin-top: 16px;">
            <label><i class="fa-solid fa-map-location-dot"></i> Delivery Address</label>
            <textarea id="addressTextInput" class="form-control address-textarea" rows="4" placeholder="House/Flat No., Building Name, Street, Area, City, State & Pincode" required></textarea>
          </div>

          <button type="submit" class="btn-save btn-save-full" style="margin-top: 20px;">
            <i class="fa-solid fa-floppy-disk"></i> Save Address
          </button>
        </form>
      </div>
    </div>
  </div>

  <!-- ================= Hero Section ================= -->
  <section class="hero">
    <div class="hero-bg"></div>
    <div class="grid-lines"></div>
    <div class="orbs" aria-hidden="true">
      <span class="orb a"></span>
      <span class="orb b"></span>
      <span class="orb c"></span>
    </div>
    <div class="wrap hero-content">
      <span class="eyebrow">Engineered in India · Elite Workstations &amp; Gaming</span>
      <h1>Your Dream Rig,<br><span class="gradient">Built Right</span></h1>
      <p>Gaming, editing, and enterprise rigs assembled by specialists, stress-benchmarked before dispatch, and backed by 3-year onsite support.</p>
      <a class="btn" id="buildNowBtn" href="cpu.php" onclick="handleBuildNowClick(event)">Build Now
        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round"><path d="M5 12h14M13 6l6 6-6 6"/></svg>
      </a>
      <div class="hero-stats">
        <div><b data-count="2400" data-suffix="+">0</b><span>PCs Delivered</span></div>
        <div><b data-count="3" data-suffix=" Yr">0</b><span>Onsite Support</span></div>
        <div><b data-count="100" data-suffix="%">0</b><span>Stress Tested</span></div>
      </div>
    </div>
  </section>

  <!-- ================= Build Process Video ================= -->
  <section class="video-showcase wrap" id="build-process">
    <div class="section-head reveal">
      <h2>The Art of Assembly</h2>
      <p>Watch as we craft high-performance machines with surgical precision.</p>
    </div>
    <div class="video-container reveal">
      <div class="video-glow"></div>
      <video autoplay loop muted playsinline class="build-video">
        <source src="src/Videos/Home Page Background/Bag video.mp4" type="video/mp4">
        Your browser does not support HTML5 video.
      </video>
      <div class="video-overlay"></div>
    </div>
  </section>

  <!-- ================= Packages ================= -->
  <section class="packages wrap">
    <div class="section-head reveal">
      <h2>Trending Packages</h2>
      <p>Curated line-ups. Fully customisable before checkout.</p>
    </div>

    <!-- Package Row 1: Gaming -->
    <div class="pkg-row" style="--accent: #ff4757" id="game">
      <div class="pkg-title reveal">
        <span class="bar"></span>
        <h3>Gaming Lineup</h3>
        <span class="tag">High FPS</span>
      </div>
      <div class="cards">
        <article class="card reveal" data-id="101">
          <div class="thumb">
            <img src="src\Images\Packages\gaming-pc.png" alt="Gaming PC" loading="lazy" width="400" height="300">
          </div>
          <div class="card-body">
            <h4>NAME</h4>
            <div class="card-foot">
              <span class="price">PRICE</span>
              <div class="card-actions">
                <button class="fav-action-btn" type="button" aria-label="Save item" onclick="toggleWishlist(this)">
                  <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                    <path d="M19 21l-7-5-7 5V5a2 2 0 0 1 2-2h10a2 2 0 0 1 2 2z"></path>
                  </svg>
                </button>
                <a href="" class="mini">VIEW</a>
              </div>
            </div>
          </div>
        </article>

        <article class="card reveal" data-id="102">
          <div class="thumb">
            <img src="src\Images\Packages\gaming-pc.png" alt="Gaming PC" loading="lazy" width="400" height="300">
          </div>
          <div class="card-body">
            <h4>NAME</h4>
            <div class="card-foot">
              <span class="price">PRICE</span>
              <div class="card-actions">
                <button class="fav-action-btn" type="button" aria-label="Save item" onclick="toggleWishlist(this)">
                  <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                    <path d="M19 21l-7-5-7 5V5a2 2 0 0 1 2-2h10a2 2 0 0 1 2 2z"></path>
                  </svg>
                </button>
                <a href="Directory/2.CPU Page/cpu.php?id=102" class="mini">VIEW</a>
              </div>
            </div>
          </div>
        </article>

        <article class="card reveal" data-id="103">
          <div class="thumb">
            <img src="src\Images\Packages\gaming-pc.png" alt="Gaming PC" loading="lazy" width="400" height="300">
          </div>
          <div class="card-body">
            <h4>NAME</h4>
            <div class="card-foot">
              <span class="price">PRICE</span>
              <div class="card-actions">
                <button class="fav-action-btn" type="button" aria-label="Save item" onclick="toggleWishlist(this)">
                  <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                    <path d="M19 21l-7-5-7 5V5a2 2 0 0 1 2-2h10a2 2 0 0 1 2 2z"></path>
                  </svg>
                </button>
                <a href="Directory/2.CPU Page/cpu.php?id=103" class="mini">VIEW</a>
              </div>
            </div>
          </div>
        </article>

        <article class="card reveal" data-id="104">
          <div class="thumb">
            <img src="src\Images\Packages\gaming-pc.png" alt="Gaming PC" loading="lazy" width="400" height="300">
          </div>
          <div class="card-body">
            <h4>NAME</h4>
            <div class="card-foot">
              <span class="price">PRICE</span>
              <div class="card-actions">
                <button class="fav-action-btn" type="button" aria-label="Save item" onclick="toggleWishlist(this)">
                  <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                    <path d="M19 21l-7-5-7 5V5a2 2 0 0 1 2-2h10a2 2 0 0 1 2 2z"></path>
                  </svg>
                </button>
                <a href="Directory/2.CPU Page/cpu.php?id=104" class="mini">VIEW</a>
              </div>
            </div>
          </div>
        </article>
      </div>
    </div>

    <!-- Package Row 2: Editor & Studio -->
    <div class="pkg-row" style="--accent: #2ed573" id="creator">
      <div class="pkg-title reveal">
        <span class="bar"></span>
        <h3>Editor &amp; Studio</h3>
        <span class="tag">Render &amp; Edit</span>
      </div>
      <div class="cards">
        <article class="card reveal" data-id="201">
          <div class="thumb">
            <img src="src\Images\Packages\creator-pc.png" alt="Creator PC" loading="lazy" width="400" height="300">
          </div>
          <div class="card-body">
            <h4>NAME</h4>
            <div class="card-foot">
              <span class="price">PRICE</span>
              <div class="card-actions">
                <button class="fav-action-btn" type="button" aria-label="Save item" onclick="toggleWishlist(this)">
                  <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                    <path d="M19 21l-7-5-7 5V5a2 2 0 0 1 2-2h10a2 2 0 0 1 2 2z"></path>
                  </svg>
                </button>
                <a href="Directory/2.CPU Page/cpu.php?id=201" class="mini">VIEW</a>
              </div>
            </div>
          </div>
        </article>

        <article class="card reveal" data-id="202">
          <div class="thumb">
            <img src="src\Images\Packages\creator-pc.png" alt="Creator PC" loading="lazy" width="400" height="300">
          </div>
          <div class="card-body">
            <h4>NAME</h4>
            <div class="card-foot">
              <span class="price">PRICE</span>
              <div class="card-actions">
                <button class="fav-action-btn" type="button" aria-label="Save item" onclick="toggleWishlist(this)">
                  <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                    <path d="M19 21l-7-5-7 5V5a2 2 0 0 1 2-2h10a2 2 0 0 1 2 2z"></path>
                  </svg>
                </button>
                <a href="Directory/2.CPU Page/cpu.php?id=202" class="mini">VIEW</a>
              </div>
            </div>
          </div>
        </article>

        <article class="card reveal" data-id="203">
          <div class="thumb">
            <img src="src\Images\Packages\creator-pc.png" alt="Creator PC" loading="lazy" width="400" height="300">
          </div>
          <div class="card-body">
            <h4>NAME</h4>
            <div class="card-foot">
              <span class="price">PRICE</span>
              <div class="card-actions">
                <button class="fav-action-btn" type="button" aria-label="Save item" onclick="toggleWishlist(this)">
                  <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                    <path d="M19 21l-7-5-7 5V5a2 2 0 0 1 2-2h10a2 2 0 0 1 2 2z"></path>
                  </svg>
                </button>
                <a href="Directory/2.CPU Page/cpu.php?id=203" class="mini">VIEW</a>
              </div>
            </div>
          </div>
        </article>

        <article class="card reveal" data-id="204">
          <div class="thumb">
            <img src="src\Images\Packages\creator-pc.png" alt="Cinematic 4K Editing PC" loading="lazy" width="400" height="300">
          </div>
          <div class="card-body">
            <h4>NAME</h4>
            <div class="card-foot">
              <span class="price">PRICE</span>
              <div class="card-actions">
                <button class="fav-action-btn" type="button" aria-label="Save item" onclick="toggleWishlist(this)">
                  <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                    <path d="M19 21l-7-5-7 5V5a2 2 0 0 1 2-2h10a2 2 0 0 1 2 2z"></path>
                  </svg>
                </button>
                <a href="Directory/2.CPU Page/cpu.php?id=204" class="mini">VIEW</a>
              </div>
            </div>
          </div>
        </article>
      </div>
    </div>

    <!-- Package Row 3: Budget -->
    <div class="pkg-row" style="--accent: #7b5cff" id="budget">
      <div class="pkg-title reveal">
        <span class="bar"></span>
        <h3>Budget Lineup</h3>
        <span class="tag">SmartBuild</span>
      </div>
      <div class="cards">
        <article class="card reveal" data-id="401">
          <div class="thumb">
            <img src="src\Images\Packages\budget-pc.png" alt="SmartBuild Lite" loading="lazy" width="400" height="300">
          </div>
          <div class="card-body">
            <h4>NAME</h4>
            <div class="card-foot">
              <span class="price">PRICE</span>
              <div class="card-actions">
                <button class="fav-action-btn" type="button" aria-label="Save item" onclick="toggleWishlist(this)">
                  <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                    <path d="M19 21l-7-5-7 5V5a2 2 0 0 1 2-2h10a2 2 0 0 1 2 2z"></path>
                  </svg>
                </button>
                <a href="Directory/2.CPU Page/cpu.php?id=401" class="mini">VIEW</a>
              </div>
            </div>
          </div>
        </article>

        <article class="card reveal" data-id="402">
          <div class="thumb">
            <img src="src\Images\Packages\budget-pc.png" alt="SmartBuild Plus" loading="lazy" width="400" height="300">
          </div>
          <div class="card-body">
            <h4>NAME</h4>
            <div class="card-foot">
              <span class="price">PRICE</span>
              <div class="card-actions">
                <button class="fav-action-btn" type="button" aria-label="Save item" onclick="toggleWishlist(this)">
                  <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                    <path d="M19 21l-7-5-7 5V5a2 2 0 0 1 2-2h10a2 2 0 0 1 2 2z"></path>
                  </svg>
                </button>
                <a href="Directory/2.CPU Page/cpu.php?id=402" class="mini">VIEW</a>
              </div>
            </div>
          </div>
        </article>

        <article class="card reveal" data-id="403">
          <div class="thumb">
            <img src="src\Images\Packages\budget-pc.png" alt="SmartBuild Prime" loading="lazy" width="400" height="300">
          </div>
          <div class="card-body">
            <h4>NAME</h4>
            <div class="card-foot">
              <span class="price">PRICE</span>
              <div class="card-actions">
                <button class="fav-action-btn" type="button" aria-label="Save item" onclick="toggleWishlist(this)">
                  <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                    <path d="M19 21l-7-5-7 5V5a2 2 0 0 1 2-2h10a2 2 0 0 1 2 2z"></path>
                  </svg>
                </button>
                <a href="Directory/2.CPU Page/cpu.php?id=403" class="mini">VIEW</a>
              </div>
            </div>
          </div>
        </article>

        <article class="card reveal" data-id="404">
          <div class="thumb">
            <img src="src\Images\Packages\budget-pc.png" alt="SmartBuild Extreme" loading="lazy" width="400" height="300">
          </div>
          <div class="card-body">
            <h4>NAME</h4>
            <div class="card-foot">
              <span class="price">PRICE</span>
              <div class="card-actions">
                <button class="fav-action-btn" type="button" aria-label="Save item" onclick="toggleWishlist(this)">
                  <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                    <path d="M19 21l-7-5-7 5V5a2 2 0 0 1 2-2h10a2 2 0 0 1 2 2z"></path>
                  </svg>
                </button>
                <a href="Directory/2.CPU Page/cpu.php?id=404" class="mini">VIEW</a>
              </div>
            </div>
          </div>
        </article>
      </div>
    </div>
  </section>

  <!-- ================= Features ================= -->
  <section class="features wrap" id="features">
    <article class="feature reveal f-1">
      <div class="f-inner">
        <div class="f-icon">
          <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/></svg>
        </div>
        <h3>3-Year Onsite Warranty</h3>
        <p>Pan-India doorstep service coverage with zero hidden diagnostic fees.</p>
      </div>
    </article>
    <article class="feature reveal f-2">
      <div class="f-inner">
        <div class="f-icon">
          <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M13 2L3 14h9l-1 8 10-12h-9l1-8z"/></svg>
        </div>
        <h3>Stress-Tested Hardware</h3>
        <p>Every rig passes a thorough 24-hour thermal, CPU, and GPU benchmark checklist before dispatch.</p>
      </div>
    </article>
    <article class="feature reveal f-3">
      <div class="f-inner">
        <div class="f-icon">
          <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M21 16V8a2 2 0 0 0-1-1.73l-7-4a2 2 0 0 0-2 0l-7 4A2 2 0 0 0 3 8v8a2 2 0 0 0 1 1.73l7 4a2 2 0 0 0 2 0l7-4A2 2 0 0 0 21 16z"/></svg>
        </div>
        <h3>Insured Express Shipping</h3>
        <p>Custom wooden-crate &amp; air-pillow packaging shipped via air priority across India.</p>
      </div>
    </article>
  </section>

  <!-- ================= Footer ================= -->
  <footer class="site-footer">
    <div class="wrap">
      <div class="foot-grid">
        <div>
          <h5>HAVA Builders</h5>
          <p class="foot-desc">
            Hand-built gaming PCs, stress-tested and safely shipped across India.
          </p>
        </div>
        <div>
          <h5>Packages</h5>
          <ul>
            <li><a href="#game">Gaming</a></li>
            <li><a href="#creator">Editing &amp; Studio</a></li>
            <li><a href="#budget">Budget</a></li>
          </ul>
        </div>
        <div>
          <h5><i class="fa-solid fa-globe"></i> Connect with Us</h5>
          <ul>
            <li><a href="https://www.facebook.com/mrbloodybala" target="_blank" rel="noopener noreferrer"><i class="fa-brands fa-facebook"></i> Facebook</a></li>
            <li><a href="https://x.com/Bala_Murugan017" target="_blank" rel="noopener noreferrer"><i class="fa-brands fa-x-twitter"></i> X (Twitter)</a></li>
            <li><a href="https://www.instagram.com/mr_bloody_bala/" target="_blank" rel="noopener noreferrer"><i class="fa-brands fa-instagram"></i> Instagram</a></li>
          </ul>
        </div>
        <div>
          <h5><i class="fa-solid fa-location-dot"></i> Reach Us</h5>
          <ul>
            <li><a href="tel:+916374007588"><i class="fa-solid fa-phone"></i> +91 6374007588</a></li>
            <li><a href="https://mail.google.com/mail/?view=cm&amp;fs=1&amp;to=balamurugan.official17@gmail.com" target="_blank" rel="noopener noreferrer"><i class="fa-solid fa-envelope"></i> balamurugan.official17@gmail.com</a></li>
            <li><span><i class="fa-solid fa-map-pin"></i> Sholinganallur 158, Chennai, Tamil Nadu</span></li>
          </ul>
        </div>
      </div>
      <div class="foot-bottom">
        <span>&copy; 2026 HAVA Builders. All rights reserved.</span>
        <span>Crafted for high performance</span>
      </div>
    </div>
  </footer>

  <script src="Index.js?v=2"></script>
</body>
</html>