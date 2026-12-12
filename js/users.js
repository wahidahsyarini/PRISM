
const USERS_API = "/prism_prototype/PRISM_PROTOTYPE/api/users.php";

const $ = (selector) => document.querySelector(selector);

let users = [];
let csrfToken = "";
let currentPage = 1;
let totalPages = 1;
let totalUsers = 0;
let searchTimer = null;

function esc(value) {
  return String(value ?? "").replace(/[&<>"']/g, (char) => ({
    "&": "&amp;",
    "<": "&lt;",
    ">": "&gt;",
    '"': "&quot;",
    "'": "&#39;"
  }[char]));
}

function icons() {
  if (window.lucide) lucide.createIcons();
}

function feedback(message, error = false) {
  const el = $("#users-feedback");
  el.textContent = message;
  el.style.color = error ? "#b91c1c" : "#15803d";
}

async function api(payload = null, query = "") {
  const options = {
    credentials: "same-origin"
  };

  if (payload !== null) {
    options.method = "POST";
    options.headers = {
      "Content-Type": "application/json",
      "X-CSRF-Token": csrfToken
    };
    options.body = JSON.stringify(payload);
  }

  const response = await fetch(USERS_API + query, options);
  const raw = await response.text();

  let result;

  try {
    result = JSON.parse(raw);
  } catch {
    throw new Error(
      `API returned an invalid response (HTTP ${response.status}).`
    );
  }

  if (!response.ok || !result.success) {
    const error = new Error(result.message || "Request failed.");
    error.field = result.field || null;
    throw error;
  }

  return result;
}

async function loadUsers(page = currentPage) {
  try {
    // Filters and paging are done by the server (20 users per page)
    const params = new URLSearchParams({
      page,
      q: $("#user-search").value.trim(),
      role: $("#user-role").value,
      status: $("#user-status").value
    });
    const result = await api(null, "?" + params.toString());

    renderUserSummary(result.summary || {});
    users = result.users || [];
    csrfToken = result.csrf || "";
    currentPage = result.page || 1;
    totalPages = result.pages || 1;
    totalUsers = result.total || 0;

    drawUsers();
    drawPager();
  } catch (error) {
    $("#users-body").innerHTML = `
      <tr>
        <td colspan="7" class="text-center py-8">
          ${esc(error.message)}
        </td>
      </tr>
    `;
    feedback(error.message, true);
  }
}

function renderUserSummary(summary) {
  const values = {
    "users-summary-total": summary.total,
    "users-summary-active": summary.active,
    "users-summary-inactive": summary.inactive
  };
  Object.entries(values).forEach(([id, value]) => {
    const target = document.getElementById(id);
    if (target) target.textContent = Number(value || 0).toLocaleString();
  });
}

function statusBadge(status) {
  return `
    <span class="pill ${status === "Active" ? "ok" : "bad"}">
      ${esc(status)}
    </span>
  `;
}

function drawPager() {
  const pager = $("#users-pager");
  if (!pager) return;
  const first = totalUsers === 0 ? 0 : (currentPage - 1) * 20 + 1;
  const last = Math.min(currentPage * 20, totalUsers);

  pager.innerHTML = `
    <span class="pager-info">Showing ${first}-${last} of ${totalUsers} users</span>
    <div class="pager-controls">
      <button class="btn secondary" type="button" id="page-prev" ${currentPage <= 1 ? "disabled" : ""}>Previous</button>
      <span class="pager-page">Page ${currentPage} of ${totalPages}</span>
      <button class="btn secondary" type="button" id="page-next" ${currentPage >= totalPages ? "disabled" : ""}>Next</button>
    </div>
  `;
  $("#page-prev").onclick = () => loadUsers(currentPage - 1);
  $("#page-next").onclick = () => loadUsers(currentPage + 1);
}

function drawUsers() {
  $("#users-body").innerHTML = users.map((user) => {
    const id = Number(user.id);
    const inactive = user.status === "Inactive";

    return `
      <tr>
        <td>${esc(user.user_code)}</td>
        <td><b>${esc(user.name)}</b></td>
        <td>${esc(user.username)}</td>
        <td>${esc(user.email)}</td>
        <td>${esc(user.role)}</td>
        <td>${statusBadge(user.status)}</td>

        <td>
          <div class="row-actions">
            <button
              class="quiet"
              type="button"
              data-edit="${id}"
              title="Edit user"
              aria-label="Edit user"
            >
              <i data-lucide="pencil" width="17"></i>
            </button>

            <button
              class="quiet"
              type="button"
              data-activity="${id}"
              title="Activity log"
              aria-label="Activity log"
            >
              <i data-lucide="clock-3" width="17"></i>
            </button>

            <button
              class="quiet danger-action"
              type="button"
              data-delete="${id}"
              title="${inactive
                ? "Delete inactive user"
                : "Set user to Inactive before deleting"}"
              aria-label="Delete user"
              ${inactive ? "" : "disabled"}
            >
              <i data-lucide="trash-2" width="17"></i>
            </button>
          </div>
        </td>
      </tr>
    `;
  }).join("") || `
    <tr>
      <td colspan="7" class="text-center py-8 text-slate-500">
        No users match these filters.
      </td>
    </tr>
  `;

  icons();
}

function closeOverlay() {
  $("#overlay-root").className = "hidden";
  $("#overlay-root").innerHTML = "";
}

function openUserForm(id = null) {
  const user = id === null
    ? null
    : users.find((item) => Number(item.id) === Number(id));

  if (id !== null && !user) {
    feedback("User not found.", true);
    return;
  }

  const editing = Boolean(user);
  const root = $("#overlay-root");

  root.className = "modal-bg";

  root.innerHTML = `
    <div class="user-modal" role="dialog"
         aria-modal="true" aria-labelledby="modal-title">

      <div class="user-modal-header">
        <h2 id="modal-title">${editing ? "Edit User" : "Add User"}</h2>

        <button class="user-close" id="close-user"
                type="button" aria-label="Close">
          <i data-lucide="x"></i>
        </button>
      </div>

      <form id="user-form">
        <div class="user-modal-body">

          <p class="text-xs text-slate-500 mb-3">
            Fields marked <span class="required-mark" aria-hidden="true">*</span> are required.
          </p>

          <div class="form-group">
            <label class="label" for="u-name">Name <span class="required-mark" aria-hidden="true">*</span></label>
            <input class="field" id="u-name" required
                   maxlength="100" value="${esc(user?.name)}" placeholder="e.g. Daniel Tan" autocomplete="name">
          </div>

          <div class="form-group">
            <label class="label" for="u-password">
              ${editing ? "New Password (optional)" : 'Password <span class="required-mark" aria-hidden="true">*</span>'}
            </label>
            <input class="field" id="u-password"
                   type="password" minlength="8"
                   autocomplete="new-password"
                   ${editing ? "" : "required"}
                   placeholder="${editing
                     ? "Leave blank to keep current password"
                     : "Minimum 8 characters"}">
          </div>

          <div class="form-group">
            <label class="label" for="u-username">Username <span class="required-mark" aria-hidden="true">*</span></label>
            <input class="field" id="u-username" required
                   maxlength="120" placeholder="e.g. daniel@prism"
                   value="${esc(user?.username)}">
          </div>

          <div class="form-group">
            <label class="label" for="u-email">Email <span class="required-mark" aria-hidden="true">*</span></label>
            <input class="field" id="u-email" required
                   type="email" maxlength="150"
                   placeholder="e.g. daniel@example.com"
                   value="${esc(user?.email)}">
          </div>

          <div class="form-group">
            <label class="label" for="u-role">Role Assignment</label>
            <select class="field" id="u-role" title="Choose the access role for this account">
              ${["Shop Admin", "Technician", "Salesperson"]
                .map((role) => `
                  <option value="${role}"
                    ${user?.role === role ? "selected" : ""}>
                    ${role}
                  </option>
                `).join("")}
            </select>
            <small class="field-hint">The role controls which areas this user can access.</small>
          </div>

          <div class="form-group">
            <label class="label" for="u-status">Account Status</label>
            <select class="field" id="u-status" title="Choose whether this account can sign in">
              <option value="Active"
                ${!editing || user.status === "Active"
                  ? "selected" : ""}>Active</option>
              <option value="Inactive"
                ${user?.status === "Inactive"
                  ? "selected" : ""}>Inactive</option>
            </select>
            <small class="field-hint">Inactive accounts cannot sign in.</small>
          </div>

          <p id="form-feedback" class="text-sm text-red-600"
             role="alert"></p>
        </div>

        <div class="user-modal-footer">
          <button type="button" class="btn secondary"
                  id="cancel-user">Cancel</button>
          <button type="submit" class="btn primary"
                  id="save-user">Save User</button>
        </div>
      </form>
    </div>
  `;

  $("#close-user").onclick = closeOverlay;
  $("#cancel-user").onclick = closeOverlay;

  $("#user-form").onsubmit = async (event) => {
    event.preventDefault();

    const button = $("#save-user");

    // Ask for confirmation before an account is deactivated
    if (
      editing &&
      user.status === "Active" &&
      $("#u-status").value === "Inactive" &&
      !confirm(`Deactivate ${user.name} (${user.username})? This user will no longer be able to log in.`)
    ) {
      return;
    }

    button.disabled = true;

    try {
      const result = await api({
        action: editing ? "update" : "create",
        id: user?.id,
        name: $("#u-name").value.trim(),
        password: $("#u-password").value,
        username: $("#u-username").value.trim(),
        email: $("#u-email").value.trim(),
        role: $("#u-role").value,
        status: $("#u-status").value
      });

      closeOverlay();
      await loadUsers();
      feedback(result.message);

    } catch (error) {
      $("#form-feedback").textContent = error.message;

      // Highlight the field that the server reported as wrong
      document.querySelectorAll("#user-form .field").forEach((field) => {
        field.style.borderColor = "";
      });
      const wrong = error.field ? $(`#u-${error.field}`) : null;
      if (wrong) {
        wrong.style.borderColor = "#dc2626";
        wrong.focus();
      }

    } finally {
      button.disabled = false;
    }
  };

  icons();
  $("#u-name").focus();
}

async function deleteUser(id) {
  const user = users.find((item) => Number(item.id) === Number(id));

  if (!user) return;

  if (user.status !== "Inactive") {
    feedback("Only Inactive users can be deleted.", true);
    return;
  }

  if (!confirm(
    `Permanently delete ${user.name}? This cannot be undone.`
  )) {
    return;
  }

  try {
    const result = await api({
      action: "delete",
      id
    });

    await loadUsers();
    feedback(result.message);

  } catch (error) {
    feedback(error.message, true);
  }
}

async function activityDrawer(id) {
  const user = users.find((item) => Number(item.id) === Number(id));
  if (!user) return;

  const root = $("#overlay-root");
  root.className = "modal-bg";

  root.innerHTML = `
    <aside class="activity-drawer" role="dialog"
           aria-modal="true" aria-labelledby="activity-title">

      <div class="user-modal-header">
        <div>
          <h2 id="activity-title">Activity Log</h2>
          <p class="text-sm text-slate-500 mt-1">
            ${esc(user.name)}
          </p>
        </div>

        <button class="user-close" id="close-activity"
                type="button" aria-label="Close">
          <i data-lucide="x"></i>
        </button>
      </div>

      <div class="activity-content" id="activity-content">
        <p class="text-sm text-slate-500">Loading activity...</p>
      </div>
    </aside>
  `;

  $("#close-activity").onclick = closeOverlay;
  icons();

  try {
    const result = await api({
      action: "activity",
      id
    });

    const activities = result.activities || [];

    $("#activity-content").innerHTML =
      activities.map((item) => `
        <div class="activity-item">
          <strong>${esc(item.action)}</strong>
          <p>${esc(item.note || "")}</p>
          <small>${esc(item.created_at || "")} by ${esc(item.actor || "-")}</small>
        </div>
      `).join("") || `
        <p class="text-sm text-slate-500">
          No recorded activity for this user.
        </p>
      `;

  } catch (error) {
    $("#activity-content").innerHTML = `
      <p class="text-sm text-red-600">
        ${esc(error.message)}
      </p>
    `;
  }
}

// Filters
$("#user-search").addEventListener("input", () => {
  clearTimeout(searchTimer);
  searchTimer = setTimeout(() => loadUsers(1), 300);
});
$("#user-role").addEventListener("change", () => loadUsers(1));
$("#user-status").addEventListener("change", () => loadUsers(1));
$("#user-search-button")?.addEventListener("click", () => loadUsers(1));
$("#user-clear-filters")?.addEventListener("click", () => {
  clearTimeout(searchTimer);
  $("#user-search").value = "";
  $("#user-role").value = "";
  $("#user-status").value = "";
  loadUsers(1);
});

// Add button
$("#add-user").addEventListener("click", () => openUserForm());

// Edit, Activity and Delete
$("#users-body").addEventListener("click", (event) => {
  const edit = event.target.closest("[data-edit]");
  const activity = event.target.closest("[data-activity]");
  const remove = event.target.closest("[data-delete]");

  if (edit) openUserForm(Number(edit.dataset.edit));
  if (activity) activityDrawer(Number(activity.dataset.activity));
  if (remove) deleteUser(Number(remove.dataset.delete));
});

// Click outside popup
$("#overlay-root").addEventListener("click", (event) => {
  if (event.target.id === "overlay-root") closeOverlay();
});

// Escape key
document.addEventListener("keydown", (event) => {
  if (event.key === "Escape") closeOverlay();
});

// Sign out
$("#signout-side").addEventListener("click", async () => {
  try {
    const response = await fetch("/prism_prototype/PRISM_PROTOTYPE/api/logout.php", {
      method: "POST",
      credentials: "same-origin"
    });

    if (!response.ok) throw new Error("Logout failed.");

    window.location.replace("/prism_prototype/PRISM_PROTOTYPE/index.php");
  } catch {
    feedback("Unable to sign out.", true);
  }
});

icons();
loadUsers();
