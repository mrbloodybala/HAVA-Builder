/* ==========================================================================
   HAVA Builders — Master Client Script (Guest Browsing + Profile & Address Gate)
   ========================================================================== */

const FIXED_OTP = "123456";
const DEFAULT_AVATAR = "src/Images/Default Profile/DARK PFP.png";
let currentUser = null;
let pendingAuthAction = null;
let pendingProfileAction = null;
let pendingAddressAction = null;
let savedCustomPackages = [];

/* Validation helpers for Profile & Delivery Address completion */
function hasCompleteProfile(user = currentUser) {
  return Boolean(
    user &&
    typeof user.name === "string" &&
    user.name.trim().length > 0 &&
    typeof user.email === "string" &&
    user.email.trim().length > 0
  );
}

function hasCompleteAddress(user = currentUser) {
  return Boolean(
    user &&
    typeof user.address === "string" &&
    user.address.trim().length > 0
  );
}

function updateBodyModalLock() {
  const anyModalOpen = Boolean(
    document.querySelector(".modal-overlay.open")
  );
  document.body.classList.toggle("modal-open", anyModalOpen);
  if (!anyModalOpen) {
    document.body.classList.remove("locked", "saved-open");
  }
}

function closeAccountDropdown() {
  const wrapper = document.querySelector(".account-dropdown-wrapper");
  if (wrapper) wrapper.classList.remove("open");
  if (document.activeElement && document.activeElement.closest(".account-dropdown-wrapper")) {
    document.activeElement.blur();
  }
}

function updateProfileAndAddressHints() {
  const profileMissing = Boolean(currentUser && !hasCompleteProfile(currentUser));
  const addressMissing = Boolean(currentUser && !hasCompleteAddress(currentUser));

  const profileLink = document.getElementById("editProfileMenuLink");
  const addressLink = document.getElementById("editAddressMenuLink");

  if (profileLink) {
    profileLink.classList.toggle("needs-info-highlight", profileMissing);
  }
  if (addressLink) {
    addressLink.classList.toggle("needs-info-highlight", addressMissing);
  }
}

/* Helper to show red inline error banner & highlight element */
function showAuthError(message, inputElement = null) {
  const errorBanner = document.getElementById("authErrorBanner");
  if (errorBanner) {
    errorBanner.innerHTML = `<i class="fa-solid fa-circle-exclamation"></i> ${message}`;
    errorBanner.style.display = "flex";
  }

  if (inputElement) {
    inputElement.classList.add("error-input");
    inputElement.focus();
  }
}

function clearAuthError() {
  const errorBanner = document.getElementById("authErrorBanner");
  if (errorBanner) {
    errorBanner.style.display = "none";
    errorBanner.innerHTML = "";
  }
  document.querySelectorAll(".form-control").forEach((input) => {
    input.classList.remove("error-input");
  });
}

/* ==========================================================================
   1. AUTHENTICATION, GUEST MODE & GATE CONTROLLERS
   ========================================================================== */

/* Toggle Guest vs Logged-in items inside Account Dropdown */
function updateAccountMenuState(isLoggedIn) {
  document.querySelectorAll(".auth-only-item").forEach((el) => {
    el.style.display = isLoggedIn ? "" : "none";
  });
  document.querySelectorAll(".guest-only-item").forEach((el) => {
    el.style.display = isLoggedIn ? "none" : "";
  });
  updateCardHeartStates();
  updateProfileAndAddressHints();
}

/* Sync nav avatar with currentUser */
function syncNavAvatar(user) {
  const navAvatar = document.getElementById("navUserAvatar");
  const navIcon = document.getElementById("navDefaultUserIcon");
  const avatarSrc = user && (user.avatar || user.image);

  if (avatarSrc && avatarSrc.trim() !== "") {
    if (navAvatar) {
      navAvatar.src = avatarSrc;
      navAvatar.style.display = "block";
    }
    if (navIcon) navIcon.style.display = "none";
  } else {
    if (navAvatar) {
      navAvatar.removeAttribute("src");
      navAvatar.style.display = "none";
    }
    if (navIcon) navIcon.style.display = "block";
  }
}

/* Open Auth Modal on Demand */
function openAuthModal(viewId = "loginView", event = null, customSubtitle = null) {
  if (event) event.preventDefault();
  closeAccountDropdown();
  closeProfileModal();
  closeAddressModal();
  closeSavedModal();
  switchAuthView(viewId);

  if (customSubtitle) {
    const subtitle = document.getElementById("authModalSubtitle");
    if (subtitle) subtitle.textContent = customSubtitle;
  }

  const modal = document.getElementById("authModal");
  if (modal) modal.classList.add("open");
  updateBodyModalLock();
}

/* Close Auth Modal so Guest can continue browsing */
function closeAuthModal() {
  const modal = document.getElementById("authModal");
  if (modal) modal.classList.remove("open");
  pendingAuthAction = null;
  clearAuthError();
  updateBodyModalLock();
}

/* Non-recursive login check: returns true if logged in, otherwise opens Login modal */
function ensureLoggedIn(subtitleMessage, resumeAction) {
  if (currentUser) return true;
  pendingAuthAction = resumeAction || null;
  openAuthModal("loginView", null, subtitleMessage);
  return false;
}

/* Gate Build Now & Saved actions behind Login -> Profile -> Delivery Address */
function requireAuthProfileAndAddress(loginMsg, profileMsg, addressMsg, onReadyAction) {
  if (!currentUser) {
    pendingAuthAction = () => {
      requireAuthProfileAndAddress(loginMsg, profileMsg, addressMsg, onReadyAction);
    };
    openAuthModal("loginView", null, loginMsg);
    return false;
  }

  if (!hasCompleteProfile(currentUser)) {
    pendingProfileAction = () => {
      requireAuthProfileAndAddress(loginMsg, profileMsg, addressMsg, onReadyAction);
    };
    openProfileModal(null, profileMsg);
    return false;
  }

  if (!hasCompleteAddress(currentUser)) {
    pendingAddressAction = () => {
      if (typeof onReadyAction === "function") {
        onReadyAction();
      }
    };
    openAddressModal(null, addressMsg);
    return false;
  }

  if (typeof onReadyAction === "function") {
    onReadyAction();
  }
  return true;
}

/* Build Now Button Gate */
function handleBuildNowClick(event) {
  const targetHref =
    event && event.currentTarget
      ? event.currentTarget.getAttribute("href") || "cpu.php"
      : "cpu.php";

  if (!currentUser || !hasCompleteProfile() || !hasCompleteAddress()) {
    if (event) event.preventDefault();
    requireAuthProfileAndAddress(
      "Please log in to start building your PC",
      "Please complete your profile details to continue to Build Now",
      "Please enter your delivery address to continue to Build Now",
      () => {
        window.location.href = targetHref;
      }
    );
  }
}

/* Protected Link Navigation Gate (e.g., My Orders) */
function handleProtectedNav(event, targetUrl, message) {
  if (!currentUser) {
    if (event) event.preventDefault();
    ensureLoggedIn(message || "Log in to continue", () => {
      window.location.href = targetUrl;
    });
  }
}

/* Switch views inside modal (Login / Signup / Forgot Password) */
function switchAuthView(viewId, event) {
  if (event) event.preventDefault();
  clearAuthError();
  document.querySelectorAll(".auth-view").forEach((v) => (v.style.display = "none"));

  const targetView = document.getElementById(viewId);
  if (targetView) targetView.style.display = "block";

  const title = document.getElementById("authModalTitle");
  const subtitle = document.getElementById("authModalSubtitle");

  if (viewId === "loginView") {
    if (title) title.textContent = "Welcome Back";
    if (subtitle) subtitle.textContent = "Log in to access HAVA Builders";
  } else if (viewId === "forgotView") {
    if (title) title.textContent = "Reset Password";
    if (subtitle) subtitle.textContent = "Recover access to your account";
    const otpSection = document.getElementById("forgotOtpSection");
    const nextBtn = document.getElementById("forgotNextBtn");
    const resetBtn = document.getElementById("forgotResetBtn");
    const forgotForm = document.getElementById("forgotForm");

    if (otpSection) otpSection.style.display = "none";
    if (nextBtn) nextBtn.style.display = "block";
    if (resetBtn) resetBtn.style.display = "none";
    if (forgotForm) forgotForm.reset();
  } else if (viewId === "signupView") {
    if (title) title.textContent = "Create Account";
    if (subtitle) subtitle.textContent = "Sign in to get started with HAVA Builders";
  }
}

/* Password Visibility Toggle */
function togglePasswordVisibility(inputId, btn) {
  const input = document.getElementById(inputId);
  if (!input) return;
  const icon = btn.querySelector("i");
  const isPass = input.type === "password";

  input.type = isPass ? "text" : "password";
  if (icon) {
    icon.classList.toggle("fa-eye", !isPass);
    icon.classList.toggle("fa-eye-slash", isPass);
  }
}

/* Auto-fill Fixed OTP */
function fillSignupOtp() {
  const otpInput = document.getElementById("signupOtp");
  if (otpInput) otpInput.value = FIXED_OTP;
  clearAuthError();
}

/* Avatar Preview & Reset */
function previewSignupImage(event) {
  const file = event.target.files[0];
  if (!file) return;

  const reader = new FileReader();
  reader.onload = (e) => {
    const preview = document.getElementById("signupImagePreview");
    if (preview) preview.src = e.target.result;
  };
  reader.readAsDataURL(file);
}

function handleRemoveSignupAvatar() {
  const preview = document.getElementById("signupImagePreview");
  const fileInput = document.getElementById("signupUploadInput");
  if (preview) preview.src = DEFAULT_AVATAR;
  if (fileInput) fileInput.value = "";
}

/* Set Logged-in State, Update UI & Run Any Pending Action */
function unlockWebsite(user) {
  currentUser = user;
  clearAuthError();

  const modal = document.getElementById("authModal");
  if (modal) modal.classList.remove("open");

  syncNavAvatar(currentUser);
  updateAccountMenuState(true);
  updateBodyModalLock();
  fetchSavedCustomPackages();

  if (typeof pendingAuthAction === "function") {
    const actionToRun = pendingAuthAction;
    pendingAuthAction = null;
    actionToRun();
  }
}

/* 1. Database Login Submit */
async function handleLoginSubmit(event) {
  event.preventDefault();
  clearAuthError();

  const emailInput = document.getElementById("loginEmail");
  const passInput = document.getElementById("loginPassword");
  const email = emailInput ? emailInput.value.trim() : "";
  const password = passInput ? passInput.value : "";

  if (!email) {
    showAuthError("Please enter your email address.", emailInput);
    return;
  }
  if (!password) {
    showAuthError("Please enter your password.", passInput);
    return;
  }

  const formData = new FormData();
  formData.append("action", "login");
  formData.append("email", email);
  formData.append("password", password);

  try {
    const res = await fetch("auth_api.php", { method: "POST", body: formData });
    const data = await res.json();

    if (data.success) {
      unlockWebsite(data.user);
    } else {
      showAuthError(data.message, emailInput);
    }
  } catch (err) {
    showAuthError("Connection error. Ensure your Apache/MySQL server is running.");
  }
}

/* 2. Database Signup Submit */
async function handleSignupSubmit(event) {
  event.preventDefault();
  clearAuthError();

  const nameInput = document.getElementById("signupName");
  const usernameInput = document.getElementById("signupUsername");
  const emailInput = document.getElementById("signupEmail");
  const otpInput = document.getElementById("signupOtp");
  const passwordInput = document.getElementById("signupPassword");
  const rePasswordInput = document.getElementById("signupRePassword");
  const fileInput = document.getElementById("signupUploadInput");

  if (otpInput.value.trim() !== FIXED_OTP) {
    showAuthError(`Invalid OTP! Please use: ${FIXED_OTP}`, otpInput);
    return;
  }

  if (passwordInput.value !== rePasswordInput.value) {
    showAuthError("Passwords do not match!", rePasswordInput);
    return;
  }

  const formData = new FormData();
  formData.append("action", "signup");
  formData.append("name", nameInput.value.trim());
  formData.append("username", usernameInput.value.trim());
  formData.append("email", emailInput.value.trim());
  formData.append("otp", otpInput.value.trim());
  formData.append("password", passwordInput.value);
  formData.append("rePassword", rePasswordInput.value);

  if (fileInput && fileInput.files.length > 0) {
    formData.append("avatar", fileInput.files[0]);
  }

  try {
    const res = await fetch("auth_api.php", { method: "POST", body: formData });
    const data = await res.json();

    if (data.success) {
      unlockWebsite(data.user);
    } else {
      showAuthError(data.message, emailInput);
    }
  } catch (err) {
    showAuthError("Signup failed. Check server connection.");
  }
}

/* 3. Forgot Password Submit */
function handleForgotNext() {
  clearAuthError();
  const emailInput = document.getElementById("forgotEmail");
  const email = emailInput ? emailInput.value.trim() : "";

  if (!email) {
    showAuthError("Please enter your registered email address.", emailInput);
    return;
  }

  const otpSection = document.getElementById("forgotOtpSection");
  const nextBtn = document.getElementById("forgotNextBtn");
  const resetBtn = document.getElementById("forgotResetBtn");

  if (otpSection) otpSection.style.display = "block";
  if (nextBtn) nextBtn.style.display = "none";
  if (resetBtn) resetBtn.style.display = "block";
}

async function handleForgotSubmit(event) {
  event.preventDefault();
  clearAuthError();

  const emailInput = document.getElementById("forgotEmail");
  const otpInput = document.getElementById("forgotOtp");
  const newPasswordInput = document.getElementById("forgotNewPassword");

  if (otpInput.value.trim() !== FIXED_OTP) {
    showAuthError(`Invalid OTP code! Please use: ${FIXED_OTP}`, otpInput);
    return;
  }

  const formData = new FormData();
  formData.append("action", "reset_password");
  formData.append("email", emailInput.value.trim());
  formData.append("otp", otpInput.value.trim());
  formData.append("newPassword", newPasswordInput.value);

  try {
    const res = await fetch("auth_api.php", { method: "POST", body: formData });
    const data = await res.json();

    if (data.success) {
      switchAuthView("loginView");
    } else {
      showAuthError(data.message, emailInput);
    }
  } catch (err) {
    showAuthError("Password reset failed. Check server connection.");
  }
}

/* 4. Log Out and Return to Guest Browsing */
async function handleProfileLogout(event) {
  if (event) event.preventDefault();
  closeAccountDropdown();

  try {
    await fetch("auth_api.php?action=logout");
  } catch (e) {
    console.warn("Logout endpoint error:", e);
  }

  localStorage.clear();
  sessionStorage.clear();
  currentUser = null;
  pendingAuthAction = null;
  pendingProfileAction = null;
  pendingAddressAction = null;
  savedCustomPackages = [];

  const loginForm = document.getElementById("loginForm");
  if (loginForm) {
    loginForm.reset();
  } else {
    const loginEmail = document.getElementById("loginEmail");
    const loginPassword = document.getElementById("loginPassword");
    if (loginEmail) loginEmail.value = "";
    if (loginPassword) loginPassword.value = "";
  }

  closeProfileModal();
  closeAddressModal();
  closeSavedModal();
  closeAuthModal();
  syncNavAvatar(null);
  updateAccountMenuState(false);
}

/* ==========================================================================
   2. PROFILE MODAL CONTROLLERS (VIEW & UPDATE USER DATA)
   ========================================================================== */

function clearProfileBanners() {
  const errBanner = document.getElementById("profileErrorBanner");
  const okBanner = document.getElementById("profileSuccessBanner");
  if (errBanner) {
    errBanner.style.display = "none";
    errBanner.innerHTML = "";
  }
  if (okBanner) {
    okBanner.style.display = "none";
    okBanner.innerHTML = "";
  }
  document.querySelectorAll("#profileUpdateForm .form-control").forEach((input) => {
    input.classList.remove("error-input");
  });
}

function showProfileError(message, inputElement = null) {
  clearProfileBanners();
  const errBanner = document.getElementById("profileErrorBanner");
  if (errBanner) {
    errBanner.innerHTML = `<i class="fa-solid fa-circle-exclamation"></i> ${message}`;
    errBanner.style.display = "flex";
  }
  if (inputElement) {
    inputElement.classList.add("error-input");
    inputElement.focus();
  }
}

function showProfileSuccess(message) {
  clearProfileBanners();
  const okBanner = document.getElementById("profileSuccessBanner");
  if (okBanner) {
    okBanner.innerHTML = `<i class="fa-solid fa-circle-check"></i> ${message}`;
    okBanner.style.display = "flex";
  }
}

/* Open Profile Modal & Populate Stored User Data */
function openProfileModal(event, customSubtitle = null) {
  if (event) event.preventDefault();
  closeAccountDropdown();

  if (!ensureLoggedIn("Log in to view your profile", () => openProfileModal(null, customSubtitle))) {
    return;
  }

  closeAddressModal();
  closeSavedModal();
  clearProfileBanners();

  const subtitleEl = document.getElementById("profileModalSubtitle");
  if (subtitleEl) {
    subtitleEl.textContent = customSubtitle || "View and update your account details";
  }

  const preview = document.getElementById("profileImagePreview");
  const nameInput = document.getElementById("profileName");
  const usernameInput = document.getElementById("profileUsername");
  const emailInput = document.getElementById("profileEmail");
  const otpGroup = document.getElementById("profileOtpGroup");
  const otpInput = document.getElementById("profileOtp");
  const fileInput = document.getElementById("profileUploadInput");
  const removeFlag = document.getElementById("removeProfileAvatarFlag");

  if (preview) preview.src = (currentUser && currentUser.avatar) || DEFAULT_AVATAR;
  if (nameInput) nameInput.value = (currentUser && currentUser.name) || "";
  if (usernameInput) usernameInput.value = (currentUser && currentUser.username) || "";
  if (emailInput) emailInput.value = (currentUser && currentUser.email) || "";
  if (otpInput) otpInput.value = "";
  if (otpGroup) otpGroup.style.display = "none";
  if (fileInput) fileInput.value = "";
  if (removeFlag) removeFlag.value = "0";

  const modal = document.getElementById("editProfileModal");
  if (modal) modal.classList.add("open");
  updateBodyModalLock();
}

function closeProfileModal() {
  const modal = document.getElementById("editProfileModal");
  if (modal) modal.classList.remove("open");
  pendingProfileAction = null;
  updateBodyModalLock();
}

/* Show OTP Field if Email is Changed */
function checkProfileEmailChanged() {
  const emailInput = document.getElementById("profileEmail");
  const otpGroup = document.getElementById("profileOtpGroup");
  const otpInput = document.getElementById("profileOtp");
  if (!emailInput || !otpGroup || !currentUser) return;

  const newEmail = emailInput.value.trim().toLowerCase();
  const oldEmail = (currentUser.email || "").trim().toLowerCase();

  if (newEmail !== "" && newEmail !== oldEmail) {
    otpGroup.style.display = "flex";
  } else {
    otpGroup.style.display = "none";
    if (otpInput) otpInput.value = "";
  }
}

/* Auto-fill Fixed OTP for Email Update */
function fillProfileOtp() {
  const otpInput = document.getElementById("profileOtp");
  if (otpInput) otpInput.value = FIXED_OTP;
  clearProfileBanners();
}

/* Preview New Profile Image */
function previewProfileImage(event) {
  const file = event.target.files[0];
  if (!file) return;

  const removeFlag = document.getElementById("removeProfileAvatarFlag");
  if (removeFlag) removeFlag.value = "0";

  const reader = new FileReader();
  reader.onload = (e) => {
    const preview = document.getElementById("profileImagePreview");
    if (preview) preview.src = e.target.result;
  };
  reader.readAsDataURL(file);
}

/* Reset Profile Image to Default */
function handleRemoveProfileAvatar() {
  const preview = document.getElementById("profileImagePreview");
  const fileInput = document.getElementById("profileUploadInput");
  const removeFlag = document.getElementById("removeProfileAvatarFlag");

  if (preview) preview.src = DEFAULT_AVATAR;
  if (fileInput) fileInput.value = "";
  if (removeFlag) removeFlag.value = "1";
}

/* Submit Updated Profile to Database */
async function handleProfileUpdateSubmit(event) {
  event.preventDefault();
  clearProfileBanners();

  const nameInput = document.getElementById("profileName");
  const emailInput = document.getElementById("profileEmail");
  const otpInput = document.getElementById("profileOtp");
  const fileInput = document.getElementById("profileUploadInput");
  const removeFlag = document.getElementById("removeProfileAvatarFlag");

  const newName = nameInput ? nameInput.value.trim() : "";
  const newEmail = emailInput ? emailInput.value.trim() : "";
  const oldEmail = currentUser ? (currentUser.email || "").trim() : "";

  if (!newName) {
    showProfileError("Name cannot be empty.", nameInput);
    return;
  }
  if (!newEmail) {
    showProfileError("Email cannot be empty.", emailInput);
    return;
  }

  const emailChanged = newEmail.toLowerCase() !== oldEmail.toLowerCase();
  if (emailChanged) {
    const enteredOtp = otpInput ? otpInput.value.trim() : "";
    if (enteredOtp !== FIXED_OTP) {
      showProfileError(`OTP required to change email! Click 'Get OTP' or enter ${FIXED_OTP}.`, otpInput);
      return;
    }
  }

  const formData = new FormData();
  formData.append("action", "update_profile");
  formData.append("name", newName);
  formData.append("email", newEmail);
  formData.append("otp", otpInput ? otpInput.value.trim() : "");
  formData.append("remove_avatar", removeFlag ? removeFlag.value : "0");

  if (fileInput && fileInput.files.length > 0) {
    formData.append("avatar", fileInput.files[0]);
  }

  try {
    const res = await fetch("auth_api.php", { method: "POST", body: formData });
    const data = await res.json();

    if (data.success) {
      currentUser = data.user ? { ...currentUser, ...data.user } : currentUser;
      if (currentUser) {
        currentUser.name = newName;
        currentUser.email = newEmail;
      }

      syncNavAvatar(currentUser);
      updateProfileAndAddressHints();

      const otpGroup = document.getElementById("profileOtpGroup");
      if (otpGroup) otpGroup.style.display = "none";
      if (otpInput) otpInput.value = "";

      showProfileSuccess("Profile updated successfully!");

      if (typeof pendingProfileAction === "function") {
        const nextAction = pendingProfileAction;
        pendingProfileAction = null;
        setTimeout(() => {
          closeProfileModal();
          nextAction();
        }, 500);
      }
    } else {
      showProfileError(data.message || "Failed to update profile.", emailInput);
    }
  } catch (err) {
    showProfileError("Server error while updating profile.");
  }
}

/* ==========================================================================
   3. ADDRESS MODAL CONTROLLERS (VIEW & UPDATE DELIVERY ADDRESS)
   ========================================================================== */

function clearAddressBanners() {
  const errBanner = document.getElementById("addressErrorBanner");
  const okBanner = document.getElementById("addressSuccessBanner");
  if (errBanner) {
    errBanner.style.display = "none";
    errBanner.innerHTML = "";
  }
  if (okBanner) {
    okBanner.style.display = "none";
    okBanner.innerHTML = "";
  }
  const addressInput = document.getElementById("addressTextInput");
  if (addressInput) addressInput.classList.remove("error-input");
}

function showAddressError(message, inputElement = null) {
  clearAddressBanners();
  const errBanner = document.getElementById("addressErrorBanner");
  if (errBanner) {
    errBanner.innerHTML = `<i class="fa-solid fa-circle-exclamation"></i> ${message}`;
    errBanner.style.display = "flex";
  }
  if (inputElement) {
    inputElement.classList.add("error-input");
    inputElement.focus();
  }
}

function showAddressSuccess(message) {
  clearAddressBanners();
  const okBanner = document.getElementById("addressSuccessBanner");
  if (okBanner) {
    okBanner.innerHTML = `<i class="fa-solid fa-circle-check"></i> ${message}`;
    okBanner.style.display = "flex";
  }
}

/* Select Address Label Pill (Home / Work / Other) */
function selectAddressLabel(label) {
  const labelInput = document.getElementById("addressLabelInput");
  if (labelInput) labelInput.value = label;

  document.querySelectorAll("#editAddressModal .label-pill").forEach((btn) => {
    if (btn.getAttribute("data-label") === label) {
      btn.classList.add("active");
    } else {
      btn.classList.remove("active");
    }
  });
}

/* Open Address Modal & Populate Saved Address */
function openAddressModal(event, customSubtitle = null) {
  if (event) event.preventDefault();
  closeAccountDropdown();

  if (!ensureLoggedIn("Log in to manage your delivery address", () => openAddressModal(null, customSubtitle))) {
    return;
  }

  closeProfileModal();
  closeSavedModal();
  clearAddressBanners();

  const subtitleEl = document.getElementById("addressModalSubtitle");
  if (subtitleEl) {
    subtitleEl.textContent = customSubtitle || "Save or update your delivery address";
  }

  const savedLabel = (currentUser && currentUser.address_label) || "Home";
  const savedAddress = (currentUser && currentUser.address) || "";

  selectAddressLabel(savedLabel);

  const addressInput = document.getElementById("addressTextInput");
  if (addressInput) addressInput.value = savedAddress;

  const modal = document.getElementById("editAddressModal");
  if (modal) modal.classList.add("open");
  updateBodyModalLock();

  if (addressInput && !savedAddress) {
    setTimeout(() => addressInput.focus(), 100);
  }
}

function closeAddressModal() {
  const modal = document.getElementById("editAddressModal");
  if (modal) modal.classList.remove("open");
  pendingAddressAction = null;
  updateBodyModalLock();
}

/* Submit Updated Address & Label to Database */
async function handleAddressUpdateSubmit(event) {
  event.preventDefault();
  clearAddressBanners();

  const labelInput = document.getElementById("addressLabelInput");
  const addressInput = document.getElementById("addressTextInput");

  const addressLabel = labelInput ? labelInput.value.trim() : "Home";
  const addressText = addressInput ? addressInput.value.trim() : "";

  if (!addressText) {
    showAddressError("Please enter your delivery address.", addressInput);
    return;
  }

  const formData = new FormData();
  formData.append("action", "update_address");
  formData.append("address_label", addressLabel);
  formData.append("address", addressText);

  try {
    const res = await fetch("auth_api.php", { method: "POST", body: formData });
    const data = await res.json();

    if (data.success) {
      currentUser = data.user ? { ...currentUser, ...data.user } : currentUser;
      if (currentUser) {
        currentUser.address_label = addressLabel;
        currentUser.address = addressText;
      }

      updateProfileAndAddressHints();
      showAddressSuccess(`Address saved under '${addressLabel}'!`);

      if (typeof pendingAddressAction === "function") {
        const nextAction = pendingAddressAction;
        pendingAddressAction = null;
        setTimeout(() => {
          closeAddressModal();
          nextAction();
        }, 500);
      }
    } else {
      showAddressError(data.message || "Failed to save address.", addressInput);
    }
  } catch (err) {
    showAddressError("Server error while saving address.");
  }
}

/* ==========================================================================
   4. UI ANIMATIONS & METRICS
   ========================================================================== */

function initReveal() {
  const items = document.querySelectorAll(".reveal");
  if (!("IntersectionObserver" in window)) {
    items.forEach((el) => el.classList.add("visible"));
    return;
  }

  const observer = new IntersectionObserver(
    (entries) => {
      entries.forEach((e) => {
        if (e.isIntersecting) {
          e.target.classList.add("visible");
          observer.unobserve(e.target);
        }
      });
    },
    { threshold: 0.15 }
  );

  items.forEach((el, index) => {
    el.style.transitionDelay = `${(index % 4) * 80}ms`;
    observer.observe(el);
  });
}

function initCounters() {
  const counterElements = document.querySelectorAll("[data-count]");
  if (!counterElements.length) return;

  function countUp(el) {
    const target = parseInt(el.getAttribute("data-count"), 10);
    const suffix = el.getAttribute("data-suffix") || "";
    let current = 0;
    const step = Math.max(1, Math.round(target / 45));

    const timer = setInterval(() => {
      current += step;
      if (current >= target) {
        current = target;
        clearInterval(timer);
      }
      el.textContent = current + suffix;
    }, 28);
  }

  if ("IntersectionObserver" in window) {
    const observer = new IntersectionObserver(
      (entries, obs) => {
        entries.forEach((e) => {
          if (e.isIntersecting) {
            countUp(e.target);
            obs.unobserve(e.target);
          }
        });
      },
      { threshold: 0.4 }
    );

    counterElements.forEach((el) => observer.observe(el));
  } else {
    counterElements.forEach((el) => countUp(el));
  }
}

/* ==========================================================================
   5. WISHLIST & SAVED CUSTOM PACKAGES (GRID VIEW — PROFILE + ADDRESS REQUIRED)
   ========================================================================== */

function formatINRPrice(num) {
  return "₹" + Math.max(0, Number(num || 0)).toLocaleString("en-IN");
}

function getWishlist() {
  try {
    const parsed = JSON.parse(localStorage.getItem("userWaitlist"));
    if (!Array.isArray(parsed)) return [];
    return [...new Set(parsed.map((id) => parseInt(id, 10)).filter((id) => !Number.isNaN(id)))];
  } catch {
    return [];
  }
}

function saveWishlist(list) {
  localStorage.setItem("userWaitlist", JSON.stringify(list));
}

async function fetchSavedCustomPackages() {
  if (!currentUser) {
    savedCustomPackages = [];
    updateSavedBadge();
    return [];
  }

  const usernameParam = encodeURIComponent(currentUser.username || "");
  try {
    const res = await fetch(
      `Selected Products.php?action=get_saved_packages&username=${usernameParam}`,
      { cache: "no-store" }
    );
    const data = await res.json();
    savedCustomPackages = data && data.success && Array.isArray(data.packages)
      ? data.packages
      : [];
  } catch (e) {
    console.warn("Could not fetch saved custom packages:", e);
  }

  updateSavedBadge();
  const savedModal = document.getElementById("savedModal");
  if (savedModal && savedModal.classList.contains("open")) {
    renderSavedItems();
  }
  return savedCustomPackages;
}

function updateSavedBadge() {
  const badge = document.getElementById("savedCountBadge");
  if (!badge) return;
  if (!currentUser) {
    badge.style.display = "none";
    badge.textContent = "0";
    return;
  }
  const count = savedCustomPackages.length + getWishlist().length;
  badge.textContent = count > 99 ? "99+" : String(count);
  badge.style.display = count > 0 ? "block" : "none";
}

function updateCardHeartStates() {
  const savedIds = currentUser ? getWishlist() : [];
  document.querySelectorAll(".card").forEach((card) => {
    const id = parseInt(card.getAttribute("data-id"), 10);
    const btn = card.querySelector(".fav-action-btn");
    if (!btn) return;

    if (savedIds.includes(id)) {
      btn.classList.add("active");
      btn.setAttribute("aria-label", "Remove from saved");
    } else {
      btn.classList.remove("active");
      btn.setAttribute("aria-label", "Save item");
    }
  });
  updateSavedBadge();
}

function performToggleWishlist(btn) {
  const card = btn.closest(".card");
  if (!card) return;

  const id = parseInt(card.getAttribute("data-id"), 10);
  let savedIds = getWishlist();

  if (savedIds.includes(id)) {
    savedIds = savedIds.filter((itemId) => itemId !== id);
  } else {
    savedIds.push(id);
  }

  saveWishlist(savedIds);
  updateCardHeartStates();

  const savedModal = document.getElementById("savedModal");
  if (savedModal && savedModal.classList.contains("open")) {
    renderSavedItems();
  }
}

function toggleWishlist(btn) {
  requireAuthProfileAndAddress(
    "Please log in to save packages",
    "Please complete your profile details before saving packages",
    "Please enter your delivery address before saving packages",
    () => performToggleWishlist(btn)
  );
}

function renderSavedItems() {
  const container = document.getElementById("savedItemsContainer");
  const subtitle = document.getElementById("savedModalSubtitle");
  const footer = document.getElementById("savedModalFooter");
  if (!container) return;

  const savedIds = getWishlist();
  const totalCount = savedCustomPackages.length + savedIds.length;
  container.innerHTML = "";

  if (subtitle) {
    subtitle.textContent =
      totalCount === 1
        ? "1 saved PC package"
        : `${totalCount} saved PC packages`;
  }

  if (footer) {
    footer.style.display = totalCount > 0 ? "flex" : "none";
  }

  if (totalCount === 0) {
    const empty = document.createElement("div");
    empty.className = "saved-empty-state";
    empty.innerHTML = `
      <i class="fa-regular fa-bookmark"></i>
      <p>No saved builds yet. Build a custom PC or tap the bookmark icon on any package card to save it here.</p>
    `;
    container.appendChild(empty);
    return;
  }

  // 1. User-Built Custom Packages from Database (Grid Cards -> Opens Selected Products.php)
  savedCustomPackages.forEach((pkg) => {
    const targetUrl = `Selected Products.php?package_id=${encodeURIComponent(pkg.id)}`;
    const cardEl = document.createElement("article");
    cardEl.className = "saved-grid-card";
    cardEl.setAttribute("role", "button");
    cardEl.setAttribute("tabindex", "0");

    const openPackagePage = () => {
      window.location.href = targetUrl;
    };

    cardEl.addEventListener("click", openPackagePage);
    cardEl.addEventListener("keydown", (e) => {
      if (e.key === "Enter" || e.key === " ") {
        e.preventDefault();
        openPackagePage();
      }
    });

    const thumb = document.createElement("div");
    thumb.className = "saved-card-thumb";

    const img = document.createElement("img");
    img.src = (pkg.package_img || "").trim() || "src/Images/Packages/gaming-pc.png";
    img.alt = pkg.package_name || "Custom PC Package";
    img.onerror = () => {
      img.onerror = null;
      img.src = "src/Images/Packages/gaming-pc.png";
    };
    thumb.appendChild(img);

    const badge = document.createElement("span");
    badge.className = "saved-card-badge";
    badge.textContent = "Custom Build";
    thumb.appendChild(badge);

    const removeBtn = document.createElement("button");
    removeBtn.type = "button";
    removeBtn.className = "saved-card-remove";
    removeBtn.setAttribute("aria-label", `Delete ${pkg.package_name}`);
    removeBtn.innerHTML = `<i class="fa-solid fa-xmark"></i>`;
    removeBtn.addEventListener("click", (e) => {
      e.stopPropagation();
      removeSavedCustomPackage(pkg.id);
    });
    thumb.appendChild(removeBtn);

    const body = document.createElement("div");
    body.className = "saved-card-body";

    const title = document.createElement("h4");
    title.className = "saved-card-title";
    title.textContent = pkg.package_name || `Custom Build #${pkg.id}`;
    body.appendChild(title);

    const metaParts = [pkg.cpu_name, pkg.gpu_name].filter(Boolean);
    if (metaParts.length > 0) {
      const meta = document.createElement("div");
      meta.className = "saved-card-meta";
      meta.textContent = metaParts.join(" · ");
      body.appendChild(meta);
    }

    const foot = document.createElement("div");
    foot.className = "saved-card-foot";

    const price = document.createElement("span");
    price.className = "saved-item-price";
    price.textContent = formatINRPrice(pkg.total_price);

    const openLink = document.createElement("a");
    openLink.href = targetUrl;
    openLink.className = "saved-open-btn";
    openLink.textContent = "Open";
    openLink.addEventListener("click", (e) => e.stopPropagation());

    foot.appendChild(price);
    foot.appendChild(openLink);
    body.appendChild(foot);

    cardEl.appendChild(thumb);
    cardEl.appendChild(body);
    container.appendChild(cardEl);
  });

  // 2. Bookmarked Home Page Packages (Grid Cards)
  savedIds.forEach((id) => {
    const card = document.querySelector(`.card[data-id="${id}"]`);
    const titleText = card?.querySelector("h4")?.textContent.trim() || `Saved Build #${id}`;
    const priceText = card?.querySelector(".price")?.textContent.trim() || "";
    const imgEl = card?.querySelector(".thumb img");
    const imgSrc = imgEl ? (imgEl.getAttribute("src") || "").trim() : "";
    const imgAlt = imgEl ? (imgEl.getAttribute("alt") || titleText) : titleText;
    const linkEl = card?.querySelector("a.mini");
    const linkHref = linkEl ? (linkEl.getAttribute("href") || "").trim() : "";

    const cardEl = document.createElement("article");
    cardEl.className = "saved-grid-card";
    if (linkHref) {
      cardEl.addEventListener("click", () => {
        window.location.href = linkHref;
      });
    }

    const thumb = document.createElement("div");
    thumb.className = "saved-card-thumb";
    if (imgSrc) {
      const img = document.createElement("img");
      img.src = imgSrc;
      img.alt = imgAlt;
      thumb.appendChild(img);
    } else {
      const fallbackIcon = document.createElement("i");
      fallbackIcon.className = "fa-solid fa-desktop";
      thumb.appendChild(fallbackIcon);
    }

    const badge = document.createElement("span");
    badge.className = "saved-card-badge badge-preset";
    badge.textContent = "Package";
    thumb.appendChild(badge);

    const removeBtn = document.createElement("button");
    removeBtn.type = "button";
    removeBtn.className = "saved-card-remove";
    removeBtn.setAttribute("aria-label", `Remove ${titleText}`);
    removeBtn.innerHTML = `<i class="fa-solid fa-xmark"></i>`;
    removeBtn.addEventListener("click", (e) => {
      e.stopPropagation();
      removeSavedItem(id);
    });
    thumb.appendChild(removeBtn);

    const body = document.createElement("div");
    body.className = "saved-card-body";

    const h4 = document.createElement("h4");
    h4.className = "saved-card-title";
    h4.textContent = titleText;
    body.appendChild(h4);

    const foot = document.createElement("div");
    foot.className = "saved-card-foot";

    if (priceText) {
      const price = document.createElement("span");
      price.className = "saved-item-price";
      price.textContent = priceText;
      foot.appendChild(price);
    }

    if (linkHref) {
      const viewLink = document.createElement("a");
      viewLink.href = linkHref;
      viewLink.className = "saved-open-btn";
      viewLink.textContent = "View";
      viewLink.addEventListener("click", (e) => e.stopPropagation());
      foot.appendChild(viewLink);
    }

    body.appendChild(foot);
    cardEl.appendChild(thumb);
    cardEl.appendChild(body);
    container.appendChild(cardEl);
  });
}

async function openSavedModalNow() {
  closeProfileModal();
  closeAddressModal();

  const modal = document.getElementById("savedModal");
  if (modal) {
    modal.classList.add("open");
    document.body.classList.add("saved-open");
  }
  updateBodyModalLock();

  renderSavedItems();
  await fetchSavedCustomPackages();
}

function openSavedModal(event) {
  if (event) event.preventDefault();
  closeAccountDropdown();

  requireAuthProfileAndAddress(
    "Please log in to view your saved builds",
    "Please complete your profile details to view Saved Builds",
    "Please enter your delivery address to view Saved Builds",
    () => openSavedModalNow()
  );
}

function closeSavedModal() {
  const modal = document.getElementById("savedModal");
  if (modal) modal.classList.remove("open");
  updateBodyModalLock();
}

async function removeSavedCustomPackage(packageId) {
  try {
    const res = await fetch("Selected Products.php?action=delete_package", {
      method: "POST",
      headers: { "Content-Type": "application/json" },
      body: JSON.stringify({
        package_id: packageId,
        username: currentUser ? currentUser.username : ""
      })
    });
    const data = await res.json();
    if (data && data.success) {
      savedCustomPackages = savedCustomPackages.filter(
        (p) => Number(p.id) !== Number(packageId)
      );
      updateSavedBadge();
      renderSavedItems();
    }
  } catch (e) {
    console.warn("Failed to delete custom package:", e);
  }
}

function removeSavedItem(id) {
  const updated = getWishlist().filter((itemId) => itemId !== id);
  saveWishlist(updated);
  updateCardHeartStates();
  renderSavedItems();
}

async function clearAllSavedItems() {
  saveWishlist([]);

  if (currentUser && savedCustomPackages.length > 0) {
    try {
      await fetch("Selected Products.php?action=clear_saved_packages", {
        method: "POST",
        headers: { "Content-Type": "application/json" },
        body: JSON.stringify({ username: currentUser.username || "" })
      });
      savedCustomPackages = [];
    } catch (e) {
      console.warn("Failed to clear custom packages:", e);
    }
  }

  updateCardHeartStates();
  renderSavedItems();
}

document.addEventListener("keydown", (event) => {
  if (event.key === "Escape") {
    closeAuthModal();
    closeSavedModal();
    closeProfileModal();
    closeAddressModal();
    closeAccountDropdown();
  }
});

/* ==========================================================================
   6. INITIALIZATION (ALLOW GUEST BROWSING BY DEFAULT)
   ========================================================================== */

document.addEventListener("DOMContentLoaded", async () => {
  initReveal();
  initCounters();
  updateAccountMenuState(false);

  // Click toggle support on Account button (prevents hover-gap misses)
  const accountWrapper = document.querySelector(".account-dropdown-wrapper");
  const accountTriggerBtn = document.getElementById("accountTriggerBtn");
  if (accountWrapper && accountTriggerBtn) {
    accountTriggerBtn.addEventListener("click", (e) => {
      e.stopPropagation();
      accountWrapper.classList.toggle("open");
    });
    document.addEventListener("click", (e) => {
      if (!accountWrapper.contains(e.target)) {
        accountWrapper.classList.remove("open");
      }
    });
  }

  try {
    const res = await fetch("auth_api.php?action=check_session", { cache: "no-store" });
    const data = await res.json();

    if (data.logged_in && data.user) {
      unlockWebsite(data.user);
    } else {
      updateAccountMenuState(false);
    }
  } catch (e) {
    updateAccountMenuState(false);
  }
});