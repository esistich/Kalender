document.addEventListener('DOMContentLoaded', function () {
    const calendarEl = document.getElementById('mk-calendar');

    // Prüfen, ob das Kalender-Element auf der Seite existiert und die FullCalendar-Bibliothek geladen wurde.
    if (!calendarEl || typeof FullCalendar === 'undefined') {
        if (!calendarEl) {
            console.error('Kalender-Fehler: Das Element #mk-calendar wurde nicht gefunden.');
        }
        if (typeof FullCalendar === 'undefined') {
            console.error('Kalender-Fehler: Die FullCalendar-Bibliothek wurde nicht geladen.');
        }
        return;
    }

    // Die von WordPress übergebenen Daten auslesen (mit Fallback-Werten).
    const restUrl = window.mkCalendarData?.restUrl || '/wp-json/mk/v1/events';
    const locale = window.mkCalendarData?.locale || document.documentElement.lang.split('-')[0] || 'de';

    // Eine neue FullCalendar-Instanz erstellen.
    const calendar = new FullCalendar.Calendar(calendarEl, {
        // Theme-System auf Bootstrap 5 setzen.
        themeSystem: 'bootstrap5',

        // Die Ansicht, die beim ersten Laden angezeigt wird.
        initialView: 'dayGridMonth',

        // Die URL, von der die Termine als JSON-Feed geladen werden.
        events: restUrl,

        // Die Sprache des Kalenders wird von WordPress übernommen
        locale: locale,

        // Konfiguration der Kopfzeile mit Navigations-Buttons und Ansichts-Umschaltern.
        headerToolbar: {
            left: 'prev,next today',
            center: 'title',
            right: 'dayGridMonth,timeGridWeek,timeGridDay'
        },

        // Zeigt die Uhrzeit bei Terminen in der Monatsansicht an.
        displayEventTime: true,

        // Passt die Darstellung der Termine an, um Uhrzeit und Titel in zwei Zeilen zu zeigen.
        eventContent: function(arg) {
            // Container für den Hauptinhalt (Uhrzeit und Titel)
            let timeHtml = arg.timeText ? '<div class="fc-event-time">' + arg.timeText + '</div>' : '';
            let titleHtml = '<div class="fc-event-title-container">' + arg.event.title + '</div>';
            let innerContent = '<div class="fc-event-inner-content">' + timeHtml + titleHtml + '</div>';

            // Pfeile initialisieren
            let startArrow = '';
            let endArrow = '';

            // Prüfen, ob der Termin über mehrere Tage geht
            let isMultiDay = false;
            if (arg.event.end) {
                let start = new Date(arg.event.start);
                let end = new Date(arg.event.end);
                end.setTime(end.getTime() - 1); // Ende ist exklusiv

                start.setHours(0, 0, 0, 0);
                end.setHours(0, 0, 0, 0);

                if (start.getTime() !== end.getTime()) {
                    isMultiDay = true;
                }
            }

            // Pfeile für mehrtägige Termine hinzufügen
            if (isMultiDay) {
                if (arg.isStart) {
                    startArrow = '<span class="fc-event-arrow fc-event-arrow-start">&larr;</span>';
                }
                if (arg.isEnd) {
                    endArrow = '<span class="fc-event-arrow fc-event-arrow-end">&rarr;</span>';
                }
            }

            // HTML zusammenbauen
            return {
                html: startArrow + innerContent + endArrow
            };
        }
    });

    // Den Kalender rendern und auf der Seite anzeigen.
    calendar.render();
});