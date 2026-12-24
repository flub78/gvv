/**
 * GVV - Messages des réservations, communs aux deux vues.
 */

/**
 * Avertissement affiché au-dessus des réservations (vues
 * chronologique et calendrier). La réservation est enregistrée : le message
 * reste affiché jusqu'à ce que l'utilisateur le ferme ou enregistre une
 * autre réservation.
 */
function showReservationWarning(message) {
    const zone = document.getElementById('reservationMessages');
    zone.replaceChildren();
    if (!message) {
        return;
    }
    const alertEl = document.createElement('div');
    alertEl.className = 'alert alert-warning alert-dismissible fade show';
    alertEl.setAttribute('role', 'alert');
    alertEl.textContent = message;
    const close = document.createElement('button');
    close.type = 'button';
    close.className = 'btn-close';
    close.setAttribute('data-bs-dismiss', 'alert');
    alertEl.appendChild(close);
    zone.appendChild(alertEl);
    zone.scrollIntoView({ block: 'nearest' });
}

/**
 * Prévient dans le formulaire, dès le choix du pilote, qu'un instructeur est
 * exigé. Le serveur applique la même règle à l'enregistrement.
 * @param {string} url adresse du contrôle
 * @param {string|number|null} reservationId réservation modifiée, ou null
 */
function watchInstructorRequirement(url, reservationId) {
    const instructor = document.getElementById('eventInstructor');
    if (instructor.disabled) {
        return; // consultation seule
    }
    const notice = document.createElement('div');
    notice.id = 'instructorNotice';
    notice.className = 'alert alert-warning py-2 mt-2 mb-0 d-none';
    notice.setAttribute('role', 'status');
    instructor.closest('.mb-3').appendChild(notice);

    const value = (id) => document.getElementById(id).value;
    const show = (message) => {
        notice.textContent = message || '';
        notice.classList.toggle('d-none', !message);
    };
    let last = 0;
    function refresh() {
        const request = ++last; // ignore les réponses dépassées
        if (!value('eventPilot') || value('eventInstructor')) {
            show(null);
            return;
        }
        const params = new URLSearchParams({
            reservation_id: reservationId || '',
            pilot_member_id: value('eventPilot'),
            aircraft_id: value('eventAircraft'),
            start_datetime: value('eventStart').replace('T', ' '),
        });
        fetch(`${url}?${params}`)
            .then((response) => response.json())
            .then((data) => { if (request === last) show(data.message); })
            .catch((error) => {
                console.error('instructor_requirement', error);
                if (request === last) show(null);
            });
    }
    // jQuery : select2 ne déclenche pas d'événement natif
    $('#eventPilot, #eventInstructor, #eventAircraft, #eventStart')
        .on('change', refresh);
    refresh();
}
