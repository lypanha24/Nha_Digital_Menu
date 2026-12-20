(() => {
  const language = window.staffLanguage;
  document.querySelectorAll('[data-staff-lang-toggle]').forEach(button => {
    const label = button.querySelector('[data-lang-label]') || button;
    label.textContent = language === 'en' ? 'ខ្មែរ' : 'English';
    button.setAttribute('aria-label', language === 'en' ? 'Switch to Khmer' : 'Switch to English');
    button.addEventListener('click', () => {
      const next = language === 'en' ? 'km' : 'en';
      const path = new URL('../', location.href).pathname;
      document.cookie = 'sauber_staff_lang=' + next + '; Path=' + path + '; Max-Age=31536000; SameSite=Lax';
      location.reload();
    });
  });
})();
