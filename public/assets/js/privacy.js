// privacy.js — opt-out / opt-in controls on /privacy.
(function () {
  'use strict';
  var status = document.getElementById('pf-status');
  function get(k) { try { return localStorage.getItem(k); } catch (e) { return null; } }
  function render() {
    status.textContent = get('pf_notrack') || get('pf_consent') === 'denied'
      ? 'Analytics are OFF for this browser.'
      : 'Analytics are ON for this browser.';
  }
  document.getElementById('pf-optout').addEventListener('click', function () {
    try { localStorage.setItem('pf_notrack', '1'); localStorage.setItem('pf_consent', 'denied'); } catch (e) {}
    render();
  });
  document.getElementById('pf-optin').addEventListener('click', function () {
    try { localStorage.removeItem('pf_notrack'); localStorage.setItem('pf_consent', 'granted'); } catch (e) {}
    render();
  });
  render();
})();
