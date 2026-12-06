/*
 * PRISM Module 1 - Profile window (every role).
 * Opens when the user clicks their name in the top bar (#profile-button).
 * Shows the role, account status, last activity and permissions, and lets the
 * user change their display name, avatar initials and password, or sign out.
 * Usability tactics: Consistent UI, Guided Interaction and Feedback, Client-Side Input Validation.
 */
(function () {
  "use strict";

  // Works from any folder: the API path is worked out from this script's own location
  const scriptSrc = document.currentScript ? document.currentScript.src : "";
  const BASE = scriptSrc.replace(/js\/profile\.js.*$/, "");
  const PROFILE_API = BASE + "api/profile.php";
  const LOGOUT_API = BASE + "api/logout.php";
  const LOGIN_PAGE = BASE + "index.php";

  // The popup carries its own styles, so it never depends on a cached stylesheet
  const PROFILE_CSS = `
/* ------------------------------------------------------------------ */
/* Profile window (js/profile.js) - opened from the name in the top bar */
/* ------------------------------------------------------------------ */
.profile-chip { cursor: pointer; }
#profile-root.hidden { display: none; }
#profile-root.profile-bg {
  position: fixed; inset: 0; z-index: 1100;
  background: rgba(9, 17, 31, .58);
  display: flex; justify-content: center; align-items: center;
  padding: 16px;
}
.profile-modal {
  background: #fff;
  width: min(960px, 100%);
  max-height: calc(100dvh - 32px);
  border-radius: 18px;
  display: flex; flex-direction: column; overflow: hidden;
  box-shadow: 0 25px 70px rgba(0, 0, 0, .22);
  color: #0f172a;
}
.profile-header {
  flex-shrink: 0;
  display: flex; align-items: center; justify-content: space-between;
  padding: 24px 28px 22px;
  border-bottom: 1px solid #e5e9f1;
}
.profile-header h2 { font-size: 22px; font-weight: 700; margin: 0; }
.profile-close { border: 0; background: transparent; color: #526580; cursor: pointer; padding: 4px; border-radius: 8px; display: inline-flex; }
.profile-close:hover { background: #f1f5f9; }
.profile-form-wrap { display: flex; flex-direction: column; min-height: 0; flex: 1; }
.profile-body { flex: 1; min-height: 0; overflow-y: auto; padding: 26px 28px 30px; overscroll-behavior: contain; }
.profile-identity { display: flex; align-items: center; gap: 16px; margin-bottom: 24px; }
.profile-avatar {
  width: 62px; height: 62px; border-radius: 50%; flex-shrink: 0;
  background: #1e293b; color: #fff;
  display: inline-flex; align-items: center; justify-content: center;
  font-size: 20px; font-weight: 700; letter-spacing: .02em;
}
.profile-name { font-size: 19px; font-weight: 700; margin: 0; }
.profile-username { font-size: 16px; color: #5b6b80; margin: 4px 0 0; }
.profile-facts { display: grid; grid-template-columns: 1fr 1fr; gap: 20px 32px; margin: 0 0 18px; }
.profile-facts dt { font-size: 16px; font-weight: 700; margin-bottom: 4px; }
.profile-facts dd { font-size: 16px; margin: 0; color: #1e293b; }
.profile-pill { display: inline-block; padding: 7px 12px; border-radius: 999px; font-size: 13px; font-weight: 700; }
.profile-pill.is-active { background: #dcfce7; color: #15803d; }
.profile-pill.is-inactive { background: #fee2e2; color: #b91c1c; }
.profile-group { margin-top: 16px; }
.profile-group.hidden { display: none; }
.profile-label { display: block; font-size: 14px; font-weight: 700; color: #526580; margin-bottom: 9px; }
.profile-input {
  width: 100%; height: 56px; padding: 0 16px;
  border: 1px solid #dbe1ea; border-radius: 10px; background: #fff;
  font: inherit; font-size: 18px; color: #0f172a;
}
.profile-input:focus { outline: none; border-color: #13b8c6; box-shadow: 0 0 0 3px rgba(19, 184, 198, .18); }
.profile-input.invalid { border-color: #dc2626; background: #fff7f7; }
.profile-input::placeholder { color: #94a3b8; font-size: 15px; }
.profile-footer {
  flex-shrink: 0;
  display: flex; align-items: center; justify-content: space-between; gap: 10px;
  padding: 26px 28px;
  border-top: 1px solid #e5e9f1; background: #fff;
}
.profile-footer-right { display: flex; gap: 10px; }
.profile-btn { min-height: 50px; padding: 0 18px; border: 0; border-radius: 10px; font: inherit; font-size: 17px; font-weight: 700; cursor: pointer; }
.profile-btn:disabled { opacity: .65; cursor: wait; }
.profile-btn.danger { background: #d94646; color: #fff; }
.profile-btn.danger:hover { background: #c53838; }
.profile-btn.light { background: #eef2f6; color: #1e293b; }
.profile-btn.light:hover { background: #e2e8f0; }
.profile-btn.save { background: #13b8c6; color: #0f172a; }
.profile-btn.save:hover { background: #10a6b3; }
@media (max-width: 640px) {
  .profile-facts { grid-template-columns: 1fr; }
  .profile-header, .profile-body, .profile-footer { padding-left: 18px; padding-right: 18px; }
}

/* Messages under fields and pop-up notifications (used by the Profile window) */
.field-error { margin:5px 0 0; font-size:12px; color:#b91c1c; }
.field-error:empty { display:none; }
#toast-root { position:fixed; right:22px; bottom:22px; display:flex; flex-direction:column; gap:8px; z-index:9999; }
.toast { padding:12px 16px; border-radius:10px; font-size:13px; font-weight:600; box-shadow:0 10px 30px rgba(15,23,42,.18); max-width:360px; }
.toast-success { background:#15803d; color:#fff; }
.toast-error { background:#b91c1c; color:#fff; }
`;

  function injectStyles() {
    if (document.getElementById("prism-profile-style")) return;
    const style = document.createElement("style");
    style.id = "prism-profile-style";
    style.textContent = PROFILE_CSS;
    document.head.appendChild(style);
  }

  const FIELDS = ["name", "initials", "new_password", "confirm_password", "current_password"];
  let csrf = "";
  let root = null;
  let lastFocus = null;

  const byId = (id) => document.getElementById(id);
  const esc = (value) => String(value ?? "").replace(/[&<>"']/g, (ch) => ({
    "&": "&amp;", "<": "&lt;", ">": "&gt;", '"': "&quot;", "'": "&#39;"
  }[ch]));

  function icons() { if (window.lucide) window.lucide.createIcons(); }

  function toast(message, error = false) {
    const box = byId("toast-root");
    if (!box) return;
    const item = document.createElement("div");
    item.className = `toast ${error ? "toast-error" : "toast-success"}`;
    item.setAttribute("role", "status");
    item.textContent = message;
    box.appendChild(item);
    setTimeout(() => item.remove(), 4000);
  }

  function formatDate(value) {
    if (!value) return "Not recorded yet";
    const date = new Date(String(value).replace(" ", "T"));
    if (Number.isNaN(date.getTime())) return value;
    return date.toLocaleDateString("en-GB", { day: "2-digit", month: "short", year: "numeric" });
  }

  function ensureRoot() {
    if (root) return root;
    root = document.createElement("div");
    root.id = "profile-root";
    root.className = "hidden";
    document.body.appendChild(root);
    root.addEventListener("mousedown", (event) => { if (event.target === root) close(); });
    document.addEventListener("keydown", (event) => {
      if (event.key === "Escape" && root && !root.classList.contains("hidden")) close();
    });
    return root;
  }

  function close() {
    if (!root) return;
    root.className = "hidden";
    root.innerHTML = "";
    if (lastFocus) lastFocus.focus();
  }

  async function signOut() {
    try { await fetch(LOGOUT_API, { method: "POST", credentials: "same-origin" }); }
    finally { window.location.replace(LOGIN_PAGE); }
  }

  function updateTopBar(profile) {
    const avatar = byId("avatar");
    const name = byId("profile-name");
    if (avatar) avatar.textContent = profile.initials;
    if (name) name.textContent = profile.name;
  }

  function showErrors(errors) {
    FIELDS.forEach((key) => {
      const input = byId(`pf-${key}`);
      const message = byId(`pf-err-${key}`);
      if (message) message.textContent = errors[key] || "";
      if (input) {
        input.classList.toggle("invalid", Boolean(errors[key]));
        input.setAttribute("aria-invalid", errors[key] ? "true" : "false");
      }
    });
    const first = FIELDS.find((key) => errors[key]);
    if (first && byId(`pf-${first}`)) byId(`pf-${first}`).focus();
  }

  function field(id, label, type, value, extra = "") {
    return `
      <div class="profile-group" id="pf-group-${id}">
        <label class="profile-label" for="pf-${id}">${label}</label>
        <input class="profile-input" id="pf-${id}" type="${type}" value="${esc(value)}" ${extra}>
        <p class="field-error" id="pf-err-${id}" role="alert"></p>
      </div>`;
  }

  function render(profile) {
    const active = profile.status === "Active";
    ensureRoot().className = "profile-bg";
    root.innerHTML = `
      <section class="profile-modal" role="dialog" aria-modal="true" aria-labelledby="profile-title">
        <header class="profile-header">
          <h2 id="profile-title">Profile</h2>
          <button type="button" class="profile-close" id="profile-close" aria-label="Close"><i data-lucide="x" width="26"></i></button>
        </header>

        <form id="profile-form" class="profile-form-wrap" novalidate>
          <div class="profile-body">
            <div class="profile-identity">
              <span class="profile-avatar" id="pf-avatar">${esc(profile.initials)}</span>
              <div>
                <p class="profile-name">${esc(profile.name)}</p>
                <p class="profile-username">${esc(profile.username)}</p>
              </div>
            </div>

            <dl class="profile-facts">
              <div><dt>Role</dt><dd>${esc(profile.role)}</dd></div>
              <div><dt>Account status</dt><dd><span class="profile-pill ${active ? "is-active" : "is-inactive"}">${esc(profile.status)}</span></dd></div>
              <div><dt>Last active</dt><dd>${esc(formatDate(profile.last_active))}</dd></div>
              <div><dt>Permissions</dt><dd>${esc(profile.permissions)}</dd></div>
            </dl>

            ${field("name", "Display name", "text", profile.name, 'maxlength="100" autocomplete="name"')}
            ${field("initials", "Avatar initials", "text", profile.initials, 'maxlength="3" autocomplete="off"')}
            ${field("new_password", "Reset Password", "password", "", 'autocomplete="new-password" placeholder="Leave blank to keep your current password"')}
            ${field("confirm_password", "Confirm Password", "password", "", 'autocomplete="new-password"')}
            ${field("current_password", "Current Password", "password", "", 'autocomplete="current-password" placeholder="Required to change your password"')}
          </div>

          <footer class="profile-footer">
            <button type="button" class="profile-btn danger" id="profile-signout">Sign out</button>
            <div class="profile-footer-right">
              <button type="button" class="profile-btn light" id="profile-cancel">Cancel</button>
              <button type="submit" class="profile-btn save" id="profile-save">Save</button>
            </div>
          </footer>
        </form>
      </section>`;

    // The current password is only asked for when the user types a new password
    const currentGroup = byId("pf-group-current_password");
    const togglePassword = () => currentGroup.classList.toggle("hidden", byId("pf-new_password").value === "");
    togglePassword();
    byId("pf-new_password").addEventListener("input", togglePassword);

    // Live preview of the avatar initials
    byId("pf-initials").addEventListener("input", (event) => {
      event.target.value = event.target.value.replace(/[^a-z]/gi, "").toUpperCase().slice(0, 3);
      byId("pf-avatar").textContent = event.target.value || profile.initials;
    });

    byId("profile-close").addEventListener("click", close);
    byId("profile-cancel").addEventListener("click", close);
    byId("profile-signout").addEventListener("click", signOut);
    byId("profile-form").addEventListener("submit", (event) => save(event, profile));
    icons();
    byId("pf-name").focus();
  }

  function validate(data) {
    const errors = {};
    if (!data.name) errors.name = "Enter your display name.";
    else if (data.name.length > 100) errors.name = "Display name must not exceed 100 characters.";
    else if (!/^[\p{L} .'\-@/]+$/u.test(data.name)) errors.name = "Display name may contain letters, spaces and . ' - @ / only.";
    if (data.initials && !/^[A-Z]{1,3}$/.test(data.initials)) errors.initials = "Avatar initials must be 1 to 3 letters.";
    if (data.new_password) {
      if (data.new_password.length < 8) errors.new_password = "New password must contain at least 8 characters.";
      if (data.confirm_password !== data.new_password) errors.confirm_password = "Passwords do not match.";
      if (!data.current_password) errors.current_password = "Enter your current password to change it.";
    } else if (data.confirm_password) {
      errors.new_password = "Enter the new password in Reset Password.";
    }
    return errors;
  }

  async function save(event, profile) {
    event.preventDefault();
    const data = {
      action: "update_profile",
      name: byId("pf-name").value.trim(),
      initials: byId("pf-initials").value.trim().toUpperCase(),
      new_password: byId("pf-new_password").value,
      confirm_password: byId("pf-confirm_password").value,
      current_password: byId("pf-current_password").value
    };
    const errors = validate(data);
    showErrors(errors);
    if (Object.keys(errors).length) return;

    const button = byId("profile-save");
    button.disabled = true;
    button.textContent = "Saving...";
    try {
      const response = await fetch(PROFILE_API, {
        method: "POST",
        credentials: "same-origin",
        headers: { "Content-Type": "application/json", "X-CSRF-Token": csrf },
        body: JSON.stringify(data)
      });
      if (response.status === 401) { window.location.replace(LOGIN_PAGE + "?expired=1"); return; }
      const result = await response.json();
      if (!response.ok || !result.success) {
        if (result.errors) showErrors(result.errors);
        else toast(result.message || "Unable to save your profile.", true);
        return;
      }
      if (result.profile) {
        updateTopBar(result.profile);
        document.dispatchEvent(new CustomEvent("prism:profile-updated", { detail: result.profile }));
      }
      close();
      toast(result.message);
    } catch {
      toast("Cannot connect to the server.", true);
    } finally {
      const again = byId("profile-save");
      if (again) { again.disabled = false; again.textContent = "Save"; }
    }
  }

  async function open(event) {
    lastFocus = event ? event.currentTarget : null;
    try {
      const response = await fetch(PROFILE_API, { credentials: "same-origin", cache: "no-store" });
      if (response.status === 401) { window.location.replace(LOGIN_PAGE + "?expired=1"); return; }
      const result = await response.json();
      if (!response.ok || !result.success || !result.profile) {
        toast(result.message || "Unable to load your profile.", true);
        return;
      }
      csrf = result.csrf || "";
      render(result.profile);
    } catch {
      toast("Cannot connect to the server.", true);
    }
  }

  function init() {
    injectStyles();
    const button = byId("profile-button");
    if (button) button.addEventListener("click", open);
  }

  window.PRISMProfile = { open, close };
  if (document.readyState === "loading") document.addEventListener("DOMContentLoaded", init);
  else init();
})();
