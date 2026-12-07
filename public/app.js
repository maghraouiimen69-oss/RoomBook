/*
 * RoomBook browser demo UI.
 *
 * This file talks to the Laravel API using fetch(). It stores the Sanctum token
 * in localStorage only for this demo. In a real production SPA you would prefer
 * HttpOnly cookies / Sanctum SPA authentication.
 */

'use strict';

const API_BASE = '/api';
const TOKEN_KEY = 'roombook_token';

const state = {
    token: localStorage.getItem(TOKEN_KEY) || '',
    me: null,
    allRooms: [],
};

const $ = (id) => document.getElementById(id);

function isAdmin() {
    return state.me?.role === 'admin';
}

function escapeHtml(value) {
    return String(value ?? '').replace(/[&<>'"]/g, (char) => ({
        '&': '&amp;',
        '<': '&lt;',
        '>': '&gt;',
        "'": '&#39;',
        '"': '&quot;',
    })[char]);
}

function showStatus(message, type = 'success', details = null) {
    const box = $('statusBox');
    box.className = `status ${type}`;
    box.textContent = details
        ? `${message}\n${JSON.stringify(details, null, 2)}`
        : message;
    box.hidden = false;
}

function showError(error) {
    showStatus(error.message || 'Request failed.', 'error', error.details);
}

async function api(method, path, body = null, auth = true) {
    const headers = { Accept: 'application/json' };

    if (body !== null) {
        headers['Content-Type'] = 'application/json';
    }

    if (auth && state.token) {
        headers.Authorization = `Bearer ${state.token}`;
    }

    const response = await fetch(`${API_BASE}${path}`, {
        method,
        headers,
        body: body === null ? undefined : JSON.stringify(body),
    });

    const raw = await response.text();
    let data = null;

    try {
        data = raw ? JSON.parse(raw) : null;
    } catch {
        data = { message: raw };
    }

    if (!response.ok) {
        if (response.status === 401 && auth) {
            clearSession();
        }

        const error = new Error(data?.message || `HTTP ${response.status}`);
        error.status = response.status;
        error.details = data;
        throw error;
    }

    return data ?? { message: 'OK' };
}

function collection(data) {
    return data?.data ?? [];
}

function toApiDateTime(localValue) {
    if (!localValue) return '';
    // datetime-local gives "YYYY-MM-DDTHH:mm"; API accepts "YYYY-MM-DD HH:mm:ss".
    return localValue.length === 16 ? `${localValue}:00` : localValue.replace('T', ' ');
}

function toLocalInput(apiValue) {
    if (!apiValue) return '';
    const date = new Date(apiValue);
    const offset = date.getTimezoneOffset() * 60000;
    return new Date(date.getTime() - offset).toISOString().slice(0, 16);
}

function commaToArray(value) {
    return value
        .split(',')
        .map((item) => item.trim())
        .filter(Boolean);
}

function updateAuthUI() {
    const loggedIn = Boolean(state.token && state.me);

    $('authState').textContent = loggedIn
        ? `Logged in: ${state.me.name} (${state.me.role})`
        : 'Not logged in';

    $('logoutBtn').hidden = !loggedIn;
    $('authSection').hidden = loggedIn;
    $('dashboard').hidden = !loggedIn;

    applyRoleUI();
}

/**
 * Hide every admin-only control for regular users.
 * The API enforces this too, this is just the UI separation.
 */
function applyRoleUI() {
    const admin = isAdmin();

    $('adminRoomPanel').hidden = !admin;
    $('roomsActionHeader').hidden = !admin;
    $('reservationsUserHeader').hidden = !admin;
    $('reservationStatusField').hidden = !admin;
    $('reservationStatusField').closest('.grid').classList.toggle('single', !admin);

    $('roomsScopeNote').textContent = admin
        ? 'Admin mode: you can add, edit and delete rooms.'
        : 'Read-only: only an administrator can add, edit or delete rooms.';

    $('reservationsScopeNote').textContent = admin
        ? 'Admin mode: showing reservations of every user.'
        : 'Showing only your own reservations.';

    $('reservationFormNote').textContent = admin
        ? 'Admins can set the reservation status.'
        : 'New reservations start as pending and are confirmed by an admin.';
}

function saveSession(data) {
    if (!data.token) {
        throw new Error('Login response did not include a token.');
    }

    state.token = data.token;
    localStorage.setItem(TOKEN_KEY, data.token);
    state.me = data.user || data.data || null;
    updateAuthUI();
}

function clearSession() {
    state.token = '';
    state.me = null;
    localStorage.removeItem(TOKEN_KEY);
    updateAuthUI();

    $('roomsTableBody').innerHTML = '';
    $('reservationsTableBody').innerHTML = '';
    $('availabilityOutput').textContent = 'Log in to check availability.';
}

async function afterLogin(data, message) {
    saveSession(data);
    await loadAllRooms();
    await Promise.all([loadRooms(), loadReservations()]);
    showStatus(`${message} Welcome, ${state.me.name}.`);
}

function renderPagination(elementId, meta) {
    const element = $(elementId);

    if (!meta) {
        element.textContent = '';
        return;
    }

    element.textContent = `Page ${meta.current_page} of ${meta.last_page} · ${meta.total} total`;
}

/* -------------------- Rooms -------------------- */

function roomFiltersQuery() {
    const params = new URLSearchParams();

    const search = $('roomSearch').value.trim();
    const location = $('roomLocation').value.trim();
    const minCapacity = $('roomMinCapacity').value.trim();
    const from = $('roomAvailableFrom').value;
    const to = $('roomAvailableTo').value;
    const perPage = $('roomPerPage').value;

    if (search) params.set('search', search);
    if (location) params.set('location', location);
    if (minCapacity) params.set('min_capacity', minCapacity);
    if (from) params.set('available_from', toApiDateTime(from));
    if (to) params.set('available_to', toApiDateTime(to));
    if (perPage) params.set('per_page', perPage);

    const query = params.toString();
    return query ? `?${query}` : '';
}

async function loadRooms() {
    const data = await api('GET', `/rooms${roomFiltersQuery()}`);
    const rooms = collection(data);
    const admin = isAdmin();
    const columnCount = admin ? 7 : 6;

    $('roomsCount').textContent = `${data.meta?.total ?? rooms.length} room(s)`;
    renderPagination('roomsPagination', data.meta);

    if (!rooms.length) {
        $('roomsTableBody').innerHTML = `<tr><td colspan="${columnCount}" class="muted">No rooms found.</td></tr>`;
        return;
    }

    $('roomsTableBody').innerHTML = rooms.map((room) => {
        const equipment = Array.isArray(room.equipment)
            ? room.equipment.join(', ')
            : '';

        const actions = admin
            ? `<td>
                    <div class="action-buttons">
                        <button type="button" class="btn" data-room-edit="${room.id}">Edit</button>
                        <button type="button" class="btn danger" data-room-delete="${room.id}">Delete</button>
                    </div>
                </td>`
            : '';

        return `
            <tr>
                <td>${room.id}</td>
                <td><strong>${escapeHtml(room.name)}</strong></td>
                <td>${room.capacity}</td>
                <td>${escapeHtml(room.location)}</td>
                <td>${escapeHtml(equipment) || '<span class="muted">—</span>'}</td>
                <td><span class="badge ${room.is_active ? 'active' : 'inactive'}">${room.is_active ? 'active' : 'inactive'}</span></td>
                ${actions}
            </tr>`;
    }).join('');
}

async function loadAllRooms() {
    const data = await api('GET', '/rooms?per_page=50');
    state.allRooms = collection(data);
    fillRoomSelects();
}

function fillRoomSelect(selectId, placeholder) {
    const select = $(selectId);
    const current = select.value;

    select.innerHTML = `<option value="">${placeholder}</option>` + state.allRooms.map((room) => (
        `<option value="${room.id}">#${room.id} — ${escapeHtml(room.name)}</option>`
    )).join('');

    if (current) {
        select.value = current;
    }
}

function fillRoomSelects() {
    fillRoomSelect('reservationRoomId', 'Select room');
    fillRoomSelect('reservationFilterRoomId', 'All rooms');
    fillRoomSelect('availabilityRoomId', 'Select room');
}

function setRoomForm(room = null) {
    $('roomId').value = room?.id ?? '';
    $('roomName').value = room?.name ?? '';
    $('roomCapacity').value = room?.capacity ?? '';
    $('roomLocationForm').value = room?.location ?? '';
    $('roomEquipment').value = Array.isArray(room?.equipment) ? room.equipment.join(', ') : '';
    $('roomIsActive').checked = room ? Boolean(room.is_active) : true;
    $('roomFormTitle').textContent = room ? `Edit room #${room.id}` : 'Create room';
    $('roomSubmitBtn').textContent = room ? 'Update room' : 'Create room';
}

function findRoom(id) {
    return state.allRooms.find((room) => String(room.id) === String(id));
}

async function deleteRoom(id) {
    if (!isAdmin()) {
        showStatus('Only administrators can delete rooms.', 'error');
        return;
    }

    if (!confirm(`Delete room #${id}? This is a soft delete.`)) return;

    try {
        await api('DELETE', `/rooms/${id}`);
        await loadAllRooms();
        await loadRooms();
        showStatus(`Room #${id} deleted.`);
    } catch (error) {
        showError(error);
    }
}

/* -------------------- Reservations -------------------- */

function reservationFiltersQuery() {
    const params = new URLSearchParams();

    const date = $('reservationDate').value;
    const roomId = $('reservationFilterRoomId').value;
    const status = $('reservationStatusFilter').value;
    const perPage = $('reservationPerPage').value;

    if (date) params.set('date', date);
    if (roomId) params.set('room_id', roomId);
    if (status) params.set('status', status);
    if (perPage) params.set('per_page', perPage);

    const query = params.toString();
    return query ? `?${query}` : '';
}

async function loadReservations() {
    const data = await api('GET', `/reservations${reservationFiltersQuery()}`);
    const reservations = collection(data);
    const admin = isAdmin();
    const columnCount = admin ? 8 : 7;

    $('reservationsCount').textContent = `${data.meta?.total ?? reservations.length} reservation(s)`;
    renderPagination('reservationsPagination', data.meta);

    if (!reservations.length) {
        $('reservationsTableBody').innerHTML = `<tr><td colspan="${columnCount}" class="muted">No reservations found.</td></tr>`;
        return;
    }

    $('reservationsTableBody').innerHTML = reservations.map((reservation) => `
        <tr>
            <td>${reservation.id}</td>
            <td>${escapeHtml(reservation.room?.name ?? `Room #${reservation.room_id}`)}</td>
            ${admin ? `<td>${escapeHtml(reservation.user?.name ?? `User #${reservation.user_id}`)}</td>` : ''}
            <td>${escapeHtml(reservation.start_at)}</td>
            <td>${escapeHtml(reservation.end_at)}</td>
            <td>${escapeHtml(reservation.purpose)}</td>
            <td><span class="badge ${reservation.status}">${reservation.status}</span></td>
            <td>
                <div class="action-buttons">
                    <button type="button" class="btn" data-reservation-edit="${reservation.id}">Edit</button>
                    <button type="button" class="btn danger" data-reservation-delete="${reservation.id}">Delete</button>
                </div>
            </td>
        </tr>`).join('');
}

function setReservationForm(reservation = null) {
    $('reservationId').value = reservation?.id ?? '';
    $('reservationRoomId').value = reservation?.room_id ?? '';
    $('reservationStatus').value = reservation?.status ?? 'pending';
    $('reservationStartAt').value = toLocalInput(reservation?.start_at);
    $('reservationEndAt').value = toLocalInput(reservation?.end_at);
    $('reservationPurpose').value = reservation?.purpose ?? '';
    $('reservationFormTitle').textContent = reservation ? `Edit reservation #${reservation.id}` : 'Create reservation';
    $('reservationSubmitBtn').textContent = reservation ? 'Update reservation' : 'Create reservation';
}

/* -------------------- Form events -------------------- */

$('loginForm').addEventListener('submit', async (event) => {
    event.preventDefault();

    try {
        const data = await api('POST', '/login', {
            email: $('loginEmail').value,
            password: $('loginPassword').value,
        }, false);

        await afterLogin(data, 'Logged in.');
    } catch (error) {
        showError(error);
    }
});

$('registerForm').addEventListener('submit', async (event) => {
    event.preventDefault();

    try {
        const data = await api('POST', '/register', {
            name: $('registerName').value,
            email: $('registerEmail').value,
            password: $('registerPassword').value,
            password_confirmation: $('registerPasswordConfirmation').value,
        }, false);

        await afterLogin(data, 'Registered.');
    } catch (error) {
        showError(error);
    }
});

$('fillAdmin').addEventListener('click', () => {
    $('loginEmail').value = 'admin@example.com';
    $('loginPassword').value = 'password';
    showStatus('Admin demo credentials filled. Click Login.');
});

$('logoutBtn').addEventListener('click', async () => {
    try {
        await api('POST', '/logout');
    } catch (error) {
        // Even if the token is already invalid, clear it locally.
    }

    clearSession();
    setRoomForm();
    setReservationForm();
    showStatus('Logged out.');
});

$('roomFilterForm').addEventListener('submit', async (event) => {
    event.preventDefault();
    try {
        await loadRooms();
    } catch (error) {
        showError(error);
    }
});

$('clearRoomFilters').addEventListener('click', async () => {
    $('roomSearch').value = '';
    $('roomLocation').value = '';
    $('roomMinCapacity').value = '';
    $('roomAvailableFrom').value = '';
    $('roomAvailableTo').value = '';
    $('roomPerPage').value = '15';
    try {
        await loadRooms();
    } catch (error) {
        showError(error);
    }
});

$('roomForm').addEventListener('submit', async (event) => {
    event.preventDefault();

    if (!isAdmin()) {
        showStatus('Only administrators can add or edit rooms.', 'error');
        return;
    }

    const id = $('roomId').value;
    const payload = {
        name: $('roomName').value,
        capacity: Number($('roomCapacity').value),
        location: $('roomLocationForm').value,
        equipment: commaToArray($('roomEquipment').value),
        is_active: $('roomIsActive').checked,
    };

    try {
        if (id) {
            await api('PUT', `/rooms/${id}`, payload);
            showStatus(`Room #${id} updated.`);
        } else {
            await api('POST', '/rooms', payload);
            showStatus('Room created.');
        }

        setRoomForm();
        await loadAllRooms();
        await loadRooms();
    } catch (error) {
        showError(error);
    }
});

$('clearRoomForm').addEventListener('click', () => setRoomForm());

$('roomsTableBody').addEventListener('click', async (event) => {
    const editButton = event.target.closest('[data-room-edit]');
    const deleteButton = event.target.closest('[data-room-delete]');

    if ((editButton || deleteButton) && !isAdmin()) {
        showStatus('Only administrators can manage rooms.', 'error');
        return;
    }

    if (editButton) {
        const room = findRoom(editButton.dataset.roomEdit);
        if (room) setRoomForm(room);
        else showStatus('Room not found in cache. Clear filters, then try again.', 'error');
    }

    if (deleteButton) {
        await deleteRoom(deleteButton.dataset.roomDelete);
    }
});

$('reservationFilterForm').addEventListener('submit', async (event) => {
    event.preventDefault();
    try {
        await loadReservations();
    } catch (error) {
        showError(error);
    }
});

$('clearReservationFilters').addEventListener('click', async () => {
    $('reservationDate').value = '';
    $('reservationFilterRoomId').value = '';
    $('reservationStatusFilter').value = '';
    $('reservationPerPage').value = '15';
    try {
        await loadReservations();
    } catch (error) {
        showError(error);
    }
});

$('reservationForm').addEventListener('submit', async (event) => {
    event.preventDefault();

    const id = $('reservationId').value;
    const payload = {
        room_id: Number($('reservationRoomId').value),
        start_at: toApiDateTime($('reservationStartAt').value),
        end_at: toApiDateTime($('reservationEndAt').value),
        purpose: $('reservationPurpose').value,
    };

    // Status is an admin-only field; regular users never send it.
    if (isAdmin()) {
        payload.status = $('reservationStatus').value;
    }

    try {
        if (id) {
            await api('PUT', `/reservations/${id}`, payload);
            showStatus(`Reservation #${id} updated.`);
        } else {
            await api('POST', '/reservations', payload);
            showStatus('Reservation created.');
        }

        setReservationForm();
        await loadReservations();
    } catch (error) {
        showError(error);
    }
});

$('clearReservationForm').addEventListener('click', () => setReservationForm());

$('reservationsTableBody').addEventListener('click', async (event) => {
    const editButton = event.target.closest('[data-reservation-edit]');
    const deleteButton = event.target.closest('[data-reservation-delete]');

    if (editButton) {
        const id = editButton.dataset.reservationEdit;

        try {
            const data = await api('GET', `/reservations/${id}`);
            setReservationForm(data.data);
            window.scrollTo({ top: document.body.scrollHeight, behavior: 'smooth' });
        } catch (error) {
            showError(error);
        }
    }

    if (deleteButton) {
        const id = deleteButton.dataset.reservationDelete;
        if (!confirm(`Delete reservation #${id}? This is a soft delete.`)) return;

        try {
            await api('DELETE', `/reservations/${id}`);
            await loadReservations();
            showStatus(`Reservation #${id} deleted.`);
        } catch (error) {
            showError(error);
        }
    }
});

$('availabilityForm').addEventListener('submit', async (event) => {
    event.preventDefault();

    const roomId = $('availabilityRoomId').value;
    const date = $('availabilityDate').value;

    if (!roomId || !date) {
        showStatus('Choose a room and date first.', 'error');
        return;
    }

    try {
        const data = await api('GET', `/rooms/${roomId}/availability?date=${date}`);
        $('availabilityOutput').textContent = JSON.stringify(data.data, null, 2);
        showStatus('Availability loaded.');
    } catch (error) {
        showError(error);
    }
});

/* -------------------- Startup -------------------- */

async function init() {
    setRoomForm();
    setReservationForm();
    updateAuthUI();

    if (!state.token) {
        return;
    }

    try {
        const data = await api('GET', '/me');
        state.me = data.data;
        updateAuthUI();

        await loadAllRooms();
        await Promise.all([loadRooms(), loadReservations()]);

        showStatus('Session restored.');
    } catch (error) {
        clearSession();
        showStatus('Saved token is invalid or expired. Please log in again.', 'error');
    }
}

init();
