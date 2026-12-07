(() => {
  const requiredMessage = 'This field is required';

  const setRequiredMessage = (field) => {
    if (!(field instanceof HTMLInputElement || field instanceof HTMLSelectElement || field instanceof HTMLTextAreaElement)) return;
    if (!field.required) return;

    field.setCustomValidity(field.validity.valueMissing ? requiredMessage : '');
  };

  document.addEventListener('invalid', (event) => {
    setRequiredMessage(event.target);
  }, true);

  document.addEventListener('input', (event) => {
    setRequiredMessage(event.target);
  });

  document.addEventListener('change', (event) => {
    setRequiredMessage(event.target);
  });
})();
