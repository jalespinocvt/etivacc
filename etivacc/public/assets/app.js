// Small progressive enhancement: confirm destructive or stock-changing submissions.
document.querySelectorAll('[data-confirm]').forEach(form => {
  form.addEventListener('submit', event => {
    const message = form.getAttribute('data-confirm') || 'Proceed with this transaction?';
    if (!window.confirm(message)) event.preventDefault();
  });
});
