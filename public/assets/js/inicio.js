/* La portada solo necesita ubicar las paradas en la regla. */
document.querySelectorAll('[data-minuto]').forEach((x) => x.style.setProperty('--minuto', x.dataset.minuto));
