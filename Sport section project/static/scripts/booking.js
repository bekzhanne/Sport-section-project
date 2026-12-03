// Asynchronous join/leave/book/cancel (section.php, profile.php). Progressive enhancement:
// every form still posts to enroll.php and works without JS; with JS, the same form is sent to
// api/enrollment.php instead and the page updates in place, without a reload.
document.addEventListener('DOMContentLoaded', () => {
    if (!window.fetch) return;

    const API_URL = 'api/enrollment.php';

    function showError(form, message) {
        clearError(form);
        const box = document.createElement('p');
        box.className = 'form-error js-enroll-error';
        box.setAttribute('role', 'alert');
        box.textContent = message;
        form.after(box);
    }

    function clearError(form) {
        const next = form.nextElementSibling;
        if (next && next.classList.contains('js-enroll-error')) next.remove();
    }

    function setField(form, name, value) {
        const field = form.elements.namedItem(name);
        if (field) field.value = value;
    }

    // Toggles a form between its two actions (join<->leave, book<->cancel) in place, instead of
    // replacing it, so it keeps the same CSRF token and element without re-rendering the page.
    function toggleForm(form, { action, label, variant, disabled }) {
        setField(form, 'action', action);
        const button = form.querySelector('button[type="submit"]');
        if (!button) return;
        button.textContent = label;
        button.classList.toggle('btn-navy', variant === 'navy');
        button.classList.toggle('btn-outline-navy', variant === 'outline');
        button.disabled = Boolean(disabled);
    }

    function placesText(available) {
        const count = Math.max(0, Number(available) || 0);
        return `${count} ${count === 1 ? 'place' : 'places'} available`;
    }

    function onMembershipSuccess(form, data) {
        const isActive = data.membership_status === 'active';
        toggleForm(form, isActive
            ? { action: 'leave_section', label: 'Leave section', variant: 'outline' }
            : { action: 'join_section', label: 'Join section', variant: 'navy', disabled: data.available_places <= 0 });

        const placesEl = document.getElementById('membership-places');
        if (placesEl && data.available_places !== null) placesEl.textContent = placesText(data.available_places);
    }

    function onBookingSuccess(form, data) {
        const isBooked = data.booking_status === 'booked';
        toggleForm(form, isBooked
            ? { action: 'cancel_class', label: 'Cancel booking', variant: 'outline' }
            : { action: 'book_class', label: 'Book class', variant: 'navy', disabled: data.available_places <= 0 });

        const card = form.closest('.schedule-card');
        const placesEl = card ? card.querySelector('.schedule-places') : null;
        if (placesEl && data.available_places !== null) placesEl.textContent = placesText(data.available_places);
    }

    function onProfileBookingSuccess(form) {
        const record = form.closest('[data-booking-id]');
        const status = record ? record.querySelector('.booking-status') : null;
        if (status) {
            status.textContent = 'Cancelled';
            status.classList.remove('is-booked');
            status.classList.add('is-cancelled');
        }
        form.remove();
    }

    async function handleSubmit(event) {
        const form = event.target;
        if (!form.classList.contains('js-enroll-form')) return;
        event.preventDefault();

        const button = form.querySelector('button[type="submit"]');
        if (button?.disabled) return; // guards against a double click while the request is in flight

        const body = new URLSearchParams(new FormData(form));
        if (button) button.disabled = true;
        form.classList.add('is-loading');
        clearError(form);

        try {
            const response = await fetch(API_URL, {
                method: 'POST',
                headers: { Accept: 'application/json' },
                body,
            });
            const payload = await response.json().catch(() => null);
            if (!response.ok || !payload || !payload.ok) {
                throw new Error(payload?.error?.message || `Request failed (HTTP ${response.status}).`);
            }

            switch (form.dataset.kind) {
                case 'membership': onMembershipSuccess(form, payload.data); break;
                case 'booking': onBookingSuccess(form, payload.data); break;
                case 'profile-booking': onProfileBookingSuccess(form); return; // form is gone, nothing left to re-enable
                default: break;
            }
        } catch (error) {
            showError(form, error instanceof TypeError
                ? 'Could not reach the server. Check your connection and try again.'
                : error.message);
            if (button) button.disabled = false; // the toggle on success sets its own final disabled state
        } finally {
            if (form.isConnected) form.classList.remove('is-loading');
        }
    }

    document.querySelectorAll('.js-enroll-form').forEach(form => {
        form.addEventListener('submit', handleSubmit);
    });
});
