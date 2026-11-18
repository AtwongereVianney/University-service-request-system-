import { readApiResponse } from './api.js';

const state = {
  csrfToken: '',
  user: null,
  requests: [],
  selectedRequestId: null,
  services: [],
  announcements: [],
  toastTimer: null,
};

const $ = function (selector, root) {
  return (root || document).querySelector(selector);
};

function escapeHtml(value) {
  return String(value == null ? '' : value).replace(/[&<>"']/g, function (character) {
    return {
      '&': '&amp;',
      '<': '&lt;',
      '>': '&gt;',
      '"': '&quot;',
      "'": '&#39;',
    }[character];
  });
}

async function apiRequest(path, options) {
  const requestOptions = options || {};
  const method = requestOptions.method || 'GET';
  const headers = {};
  const fetchOptions = {
    method: method,
    credentials: 'same-origin',
    headers: headers,
  };

  if (requestOptions.body instanceof FormData) {
    fetchOptions.body = requestOptions.body;
  } else if (requestOptions.body !== undefined) {
    headers['Content-Type'] = 'application/json';
    fetchOptions.body = JSON.stringify(requestOptions.body);
  }

  if (method !== 'GET') {
    headers['X-CSRF-Token'] = state.csrfToken;
  }

  let response;
  try {
    response = await fetch(path, fetchOptions);
  } catch (error) {
    throw new Error('The admin service could not be reached. Check that the PHP API is running.');
  }

  const result = await readApiResponse(response);

  if (!response.ok) {
    if (response.status === 401) {
      showLogin();
    }
    throw new Error(result.error || 'The request could not be completed.');
  }

  return result.data;
}

function showToast(message, isError) {
  const toast = $('#toast');
  toast.textContent = message;
  toast.classList.toggle('is-error', Boolean(isError));
  toast.classList.add('is-visible');
  window.clearTimeout(state.toastTimer);
  state.toastTimer = window.setTimeout(function () {
    toast.classList.remove('is-visible');
  }, 3600);
}

function showLogin(message) {
  state.user = null;
  $('#loginPanel').hidden = false;
  $('#adminApp').hidden = true;
  if (message) {
    const form = $('#loginForm');
    let messageElement = $('#loginMessage', form);
    if (!messageElement) {
      messageElement = document.createElement('p');
      messageElement.id = 'loginMessage';
      messageElement.className = 'login-message';
      messageElement.setAttribute('role', 'alert');
      form.insertBefore(messageElement, form.querySelector('button'));
    }
    messageElement.textContent = message;
  }
}

function showDashboard(user) {
  state.user = user;
  $('#loginPanel').hidden = true;
  $('#adminApp').hidden = false;
  $('#staffName').textContent = user.name;
  $('#staffInitials').textContent = user.name.trim().charAt(0).toUpperCase();
  $('#loginMessage')?.remove();
}

function formatDate(value) {
  const date = new Date(value);
  return Number.isNaN(date.getTime()) ? '—' : date.toLocaleString();
}

function statusLabel(status) {
  return {
    submitted: 'New',
    in_progress: 'In progress',
    resolved: 'Resolved',
    closed: 'Closed',
  }[status] || status;
}

function showView(viewName) {
  document.querySelectorAll('.dashboard-view').forEach(function (view) {
    const active = view.id === 'view-' + viewName;
    view.classList.toggle('is-visible', active);
    view.hidden = !active;
  });
  document.querySelectorAll('.admin-nav [data-view]').forEach(function (button) {
    button.classList.toggle('is-active', button.dataset.view === viewName);
  });
  $('#sidebar').classList.remove('is-open');
}

async function loadRequests() {
  const tbody = $('#requestRows');
  tbody.innerHTML = '<tr><td class="loading-row" colspan="5">Loading requests…</td></tr>';
  const result = await apiRequest('/api/admin/requests.php');
  state.requests = result.requests;
  renderRequestRows();

  const counts = result.counts;
  Object.keys(counts).forEach(function (status) {
    const counter = $('[data-count="' + status + '"]');
    if (counter) counter.textContent = counts[status];
  });
  $('[data-count="total"]').textContent = Object.values(counts).reduce(function (sum, count) {
    return sum + count;
  }, 0);

  if (state.selectedRequestId && state.requests.some(function (request) {
    return Number(request.id) === Number(state.selectedRequestId);
  })) {
    selectRequest(state.selectedRequestId);
  } else if (state.requests.length) {
    selectRequest(state.requests[0].id);
  } else {
    state.selectedRequestId = null;
    $('#requestDetails').innerHTML = '<div class="detail-empty"><span class="empty-icon">✓</span><h2>Inbox is clear</h2><p>New student requests will appear here.</p></div>';
  }
}

function renderRequestRows() {
  const search = $('#requestSearch').value.trim().toLowerCase();
  const status = $('#requestStatusFilter').value;
  const requests = state.requests.filter(function (request) {
    const matchesStatus = !status || request.status === status;
    const text = [request.reference, request.fullName, request.email, request.serviceName, request.subject]
      .join(' ')
      .toLowerCase();
    return matchesStatus && (!search || text.includes(search));
  });

  $('#requestListCount').textContent = requests.length + ' shown · ' + state.requests.length + ' total';
  $('#requestEmpty').hidden = requests.length > 0;
  $('#requestRows').innerHTML = requests.map(function (request) {
    const isSelected = Number(request.id) === Number(state.selectedRequestId);
    return `<tr class="request-row${isSelected ? ' is-selected' : ''}" data-request-id="${Number(request.id)}">
      <td><button class="request-link" type="button" data-open-request="${Number(request.id)}">${escapeHtml(request.reference)}</button><span class="request-sub">${escapeHtml(request.subject)}</span></td>
      <td><span class="request-student">${escapeHtml(request.fullName)}</span><span class="request-sub">${escapeHtml(request.regNumber)}</span></td>
      <td>${escapeHtml(request.serviceName)}</td>
      <td><span class="status-pill" data-status="${escapeHtml(request.status)}">${escapeHtml(statusLabel(request.status))}</span></td>
      <td>${escapeHtml(formatDate(request.submittedAt))}</td>
    </tr>`;
  }).join('');
}

function selectRequest(requestId) {
  const request = state.requests.find(function (item) {
    return Number(item.id) === Number(requestId);
  });
  if (!request) return;

  state.selectedRequestId = request.id;
  renderRequestRows();
  $('#requestDetails').innerHTML = `<div class="detail-top">
      <div><span class="detail-ref">${escapeHtml(request.reference)}</span><h2>${escapeHtml(request.subject)}</h2></div>
      <span class="status-pill" data-status="${escapeHtml(request.status)}">${escapeHtml(statusLabel(request.status))}</span>
    </div>
    <div class="detail-section"><h3>Student details</h3>
      <p><strong>${escapeHtml(request.fullName)}</strong> · ${escapeHtml(request.regNumber)}</p>
      <p><a href="mailto:${escapeHtml(request.email)}">${escapeHtml(request.email)}</a></p>
      <p>${escapeHtml(request.phone || 'No phone number provided')}</p>
    </div>
    <div class="detail-section"><h3>Request</h3><p>${escapeHtml(request.serviceName)} · ${escapeHtml(request.office)}</p>
      <p class="detail-description">${escapeHtml(request.description)}</p><p>Submitted ${escapeHtml(formatDate(request.submittedAt))}</p>
    </div>
    <form class="detail-section" id="statusForm">
      <h3>Update progress</h3>
      <label for="requestStatus">Request status</label>
      <select id="requestStatus" name="status">
        <option value="submitted"${request.status === 'submitted' ? ' selected' : ''}>New</option>
        <option value="in_progress"${request.status === 'in_progress' ? ' selected' : ''}>In progress</option>
        <option value="resolved"${request.status === 'resolved' ? ' selected' : ''}>Resolved</option>
        <option value="closed"${request.status === 'closed' ? ' selected' : ''}>Closed</option>
      </select>
      <button class="button button-primary detail-action" type="submit">Save status</button>
    </form>
    <section class="detail-section"><h3>Staff notes</h3>
      <ul class="note-list" id="noteList"><li class="loading-row">Loading notes…</li></ul>
      <form id="noteForm"><label for="newNote">Add an internal note</label><textarea id="newNote" name="note" maxlength="2000" required placeholder="Record follow-up or handover details"></textarea><button class="button button-secondary detail-action" type="submit">Add note</button></form>
    </section>
    <section class="detail-section"><h3>Request documents</h3>
      <ul class="attachment-list" id="attachmentList"><li class="loading-row">Loading files…</li></ul>
      <form class="upload-form" id="uploadForm" enctype="multipart/form-data"><input type="hidden" name="requestId" value="${Number(request.id)}"><input type="file" name="attachment" accept=".pdf,.jpg,.jpeg,.png,application/pdf,image/jpeg,image/png" required><button class="button button-secondary" type="submit">Upload document</button></form>
      <small class="upload-hint">PDF, JPG or PNG · up to 5 MB</small>
    </section>`;

  loadRequestNotes(request.id);
  loadRequestAttachments(request.id);
}

async function loadRequestNotes(requestId) {
  try {
    const notes = await apiRequest('/api/admin/notes.php?requestId=' + encodeURIComponent(requestId));
    const list = $('#noteList');
    if (!list || Number(state.selectedRequestId) !== Number(requestId)) return;
    list.innerHTML = notes.length ? notes.map(function (note) {
      return `<li class="note-item"><p>${escapeHtml(note.note)}</p><small>${escapeHtml(note.author)} · ${escapeHtml(formatDate(note.createdAt))}</small></li>`;
    }).join('') : '<li class="upload-hint">No staff notes yet.</li>';
  } catch (error) {
    showToast(error.message, true);
  }
}

async function loadRequestAttachments(requestId) {
  try {
    const files = await apiRequest('/api/admin/uploads.php?requestId=' + encodeURIComponent(requestId));
    const list = $('#attachmentList');
    if (!list || Number(state.selectedRequestId) !== Number(requestId)) return;
    list.innerHTML = files.length ? files.map(function (file) {
      return `<li><a href="/api/admin/download.php?id=${Number(file.id)}">${escapeHtml(file.originalName)}</a><br><small>${Math.ceil(Number(file.fileSize) / 1024)} KB · ${escapeHtml(formatDate(file.uploadedAt))}</small></li>`;
    }).join('') : '<li class="upload-hint">No documents uploaded yet.</li>';
  } catch (error) {
    showToast(error.message, true);
  }
}

async function loadServices() {
  state.services = await apiRequest('/api/admin/services.php');
  $('#serviceList').innerHTML = state.services.length ? state.services.map(function (service) {
    return `<article class="managed-item"><div class="managed-item-main"><strong>${escapeHtml(service.name)}</strong><small>${escapeHtml(service.office)} · ${Number(service.active) ? 'Available' : 'Hidden'}</small></div><button type="button" class="button button-secondary" data-edit-service="${escapeHtml(service.slug)}">Edit</button></article>`;
  }).join('') : '<p class="empty-state">No services available.</p>';

  const options = state.services.map(function (service) {
    return new Option(service.name, service.slug);
  });
  const select = $('#announcementForm select[name="serviceSlug"]');
  select.replaceChildren(new Option('All services', ''));
  options.forEach(function (option) { select.add(option); });
}

async function loadAnnouncements() {
  state.announcements = await apiRequest('/api/admin/announcements.php');
  $('#announcementList').innerHTML = state.announcements.length ? state.announcements.map(function (announcement) {
    return `<article class="managed-item"><div class="managed-item-main"><strong>${escapeHtml(announcement.title)}</strong><small>${escapeHtml(announcement.serviceName || 'All services')} · ${Number(announcement.published) ? 'Published' : 'Draft'}</small></div><button type="button" class="button button-secondary" data-edit-announcement="${Number(announcement.id)}">Edit</button></article>`;
  }).join('') : '<p class="empty-state">No announcements yet.</p>';
}

function clearServiceForm() {
  const form = $('#serviceForm');
  form.reset();
  form.elements.slug.disabled = false;
  form.elements.active.checked = true;
  $('#serviceFormTitle').textContent = 'Add a service';
}

function editService(slug) {
  const service = state.services.find(function (item) { return item.slug === slug; });
  if (!service) return;
  const form = $('#serviceForm');
  form.elements.name.value = service.name;
  form.elements.slug.value = service.slug;
  form.elements.slug.disabled = true;
  form.elements.description.value = service.description;
  form.elements.office.value = service.office;
  form.elements.featured.checked = Number(service.featured) === 1;
  form.elements.active.checked = Number(service.active) === 1;
  $('#serviceFormTitle').textContent = 'Edit service';
  form.scrollIntoView({ behavior: 'smooth', block: 'start' });
}

function clearAnnouncementForm() {
  const form = $('#announcementForm');
  form.reset();
  form.elements.id.value = '';
  form.elements.published.checked = true;
  $('#announcementFormTitle').textContent = 'Create announcement';
  $('#deleteAnnouncement').hidden = true;
}

function editAnnouncement(id) {
  const announcement = state.announcements.find(function (item) { return Number(item.id) === Number(id); });
  if (!announcement) return;
  const form = $('#announcementForm');
  form.elements.id.value = announcement.id;
  form.elements.title.value = announcement.title;
  form.elements.body.value = announcement.body;
  form.elements.serviceSlug.value = announcement.serviceSlug || '';
  form.elements.published.checked = Number(announcement.published) === 1;
  $('#announcementFormTitle').textContent = 'Edit announcement';
  $('#deleteAnnouncement').hidden = false;
  form.scrollIntoView({ behavior: 'smooth', block: 'start' });
}

async function loadContact() {
  const contact = await apiRequest('/api/admin/contact.php');
  const form = $('#contactForm');
  Object.keys(contact).forEach(function (field) {
    if (form.elements[field]) form.elements[field].value = contact[field];
  });
}

async function loadDashboard() {
  showView('requests');
  try {
    await Promise.all([loadRequests(), loadServices(), loadAnnouncements(), loadContact()]);
  } catch (error) {
    showToast(error.message, true);
  }
}

function formValues(form) {
  return Object.fromEntries(new FormData(form));
}

function initializeLogin() {
  $('#loginForm').addEventListener('submit', async function (event) {
    event.preventDefault();
    const form = event.currentTarget;
    const submit = form.querySelector('button[type="submit"]');
    submit.disabled = true;
    submit.textContent = 'Signing in…';

    try {
      const result = await apiRequest('/api/admin/auth.php', {
        method: 'POST',
        body: formValues(form),
      });
      state.csrfToken = result.csrfToken;
      showDashboard(result.user);
      form.reset();
      await loadDashboard();
    } catch (error) {
      showLogin(error.message);
    } finally {
      submit.disabled = false;
      submit.textContent = 'Sign in';
    }
  });

  $('#logoutButton').addEventListener('click', async function () {
    try {
      await apiRequest('/api/admin/auth.php', {
        method: 'POST',
        body: { action: 'logout' },
      });
      const session = await apiRequest('/api/admin/auth.php');
      state.csrfToken = session.csrfToken;
      showLogin();
    } catch (error) {
      showToast(error.message, true);
    }
  });
}

function initializeRequestActions() {
  $('#refreshRequests').addEventListener('click', function () {
    loadRequests().catch(function (error) { showToast(error.message, true); });
  });
  $('#requestSearch').addEventListener('input', renderRequestRows);
  $('#requestStatusFilter').addEventListener('change', renderRequestRows);
  $('#requestRows').addEventListener('click', function (event) {
    const button = event.target.closest('[data-open-request]');
    const row = event.target.closest('[data-request-id]');
    const id = button ? button.dataset.openRequest : row && row.dataset.requestId;
    if (id) selectRequest(id);
  });

  $('#requestDetails').addEventListener('submit', async function (event) {
    event.preventDefault();
    const form = event.target;
    const requestId = state.selectedRequestId;

    if (form.id === 'statusForm') {
      try {
        await apiRequest('/api/admin/requests.php', {
          method: 'POST',
          body: { id: requestId, status: form.elements.status.value },
        });
        showToast('Request status updated.');
        await loadRequests();
      } catch (error) {
        showToast(error.message, true);
      }
    }

    if (form.id === 'noteForm') {
      const note = form.elements.note.value.trim();
      if (!note) return;
      try {
        await apiRequest('/api/admin/notes.php', {
          method: 'POST',
          body: { requestId: requestId, note: note },
        });
        form.reset();
        await loadRequestNotes(requestId);
        showToast('Internal note added.');
      } catch (error) {
        showToast(error.message, true);
      }
    }

    if (form.id === 'uploadForm') {
      const file = form.elements.attachment.files[0];
      if (!file) return;
      if (file.size > 5 * 1024 * 1024) {
        showToast('Choose a file smaller than 5 MB.', true);
        return;
      }
      const button = form.querySelector('button[type="submit"]');
      button.disabled = true;
      try {
        await apiRequest('/api/admin/uploads.php', {
          method: 'POST',
          body: new FormData(form),
        });
        form.reset();
        await loadRequestAttachments(requestId);
        showToast('Document uploaded securely.');
      } catch (error) {
        showToast(error.message, true);
      } finally {
        button.disabled = false;
      }
    }
  });
}

function initializeContentActions() {
  $('#newService').addEventListener('click', clearServiceForm);
  $('#serviceList').addEventListener('click', function (event) {
    const button = event.target.closest('[data-edit-service]');
    if (button) editService(button.dataset.editService);
  });
  $('#serviceForm').addEventListener('reset', function (event) {
    const form = event.currentTarget;
    form.elements.slug.disabled = false;
    form.elements.active.checked = true;
    $('#serviceFormTitle').textContent = 'Add a service';
  });
  $('#serviceForm').addEventListener('submit', async function (event) {
    event.preventDefault();
    const form = event.currentTarget;
    const values = formValues(form);
    values.featured = form.elements.featured.checked;
    values.active = form.elements.active.checked;
    form.elements.slug.disabled = false;
    try {
      await apiRequest('/api/admin/services.php', { method: 'POST', body: values });
      await loadServices();
      clearServiceForm();
      showToast('Service saved.');
    } catch (error) {
      showToast(error.message, true);
    }
  });

  $('#newAnnouncement').addEventListener('click', clearAnnouncementForm);
  $('#announcementList').addEventListener('click', function (event) {
    const button = event.target.closest('[data-edit-announcement]');
    if (button) editAnnouncement(button.dataset.editAnnouncement);
  });
  $('#announcementForm').addEventListener('reset', function (event) {
    const form = event.currentTarget;
    form.elements.id.value = '';
    form.elements.published.checked = true;
    $('#announcementFormTitle').textContent = 'Create announcement';
    $('#deleteAnnouncement').hidden = true;
  });
  $('#announcementForm').addEventListener('submit', async function (event) {
    event.preventDefault();
    const form = event.currentTarget;
    const values = formValues(form);
    values.published = form.elements.published.checked;
    try {
      await apiRequest('/api/admin/announcements.php', { method: 'POST', body: values });
      await loadAnnouncements();
      clearAnnouncementForm();
      showToast('Announcement saved.');
    } catch (error) {
      showToast(error.message, true);
    }
  });
  $('#deleteAnnouncement').addEventListener('click', async function () {
    const id = $('#announcementForm').elements.id.value;
    if (!id || !window.confirm('Delete this announcement? This cannot be undone.')) return;
    try {
      await apiRequest('/api/admin/announcements.php', {
        method: 'POST',
        body: { action: 'delete', id: id },
      });
      await loadAnnouncements();
      clearAnnouncementForm();
      showToast('Announcement deleted.');
    } catch (error) {
      showToast(error.message, true);
    }
  });

  $('#contactForm').addEventListener('submit', async function (event) {
    event.preventDefault();
    try {
      await apiRequest('/api/admin/contact.php', {
        method: 'POST',
        body: formValues(event.currentTarget),
      });
      showToast('Office details updated.');
    } catch (error) {
      showToast(error.message, true);
    }
  });
}

function initializeNavigation() {
  document.querySelectorAll('.admin-nav [data-view]').forEach(function (button) {
    button.addEventListener('click', function () {
      showView(button.dataset.view);
    });
  });
  $('#menuButton').addEventListener('click', function () {
    $('#sidebar').classList.toggle('is-open');
  });
}

async function startAdmin() {
  initializeLogin();
  initializeRequestActions();
  initializeContentActions();
  initializeNavigation();
  showLogin();

  try {
    const session = await apiRequest('/api/admin/auth.php');
    state.csrfToken = session.csrfToken;
    if (session.user) {
      showDashboard(session.user);
      await loadDashboard();
    }
  } catch (error) {
    showLogin(error.message);
  }
}

document.addEventListener('DOMContentLoaded', startAdmin);
