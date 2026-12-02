<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="referrer" content="no-referrer">
<title>Set password · SathiConnect</title>
<style>body{font-family:system-ui,sans-serif;max-width:28rem;margin:4rem auto;padding:0 1rem;color:#1f2937}h1{color:#0f766e}label{display:block;margin-top:1rem}input{width:100%;padding:.5rem;box-sizing:border-box}button{margin-top:1.25rem;padding:.6rem 1rem;background:#0f766e;color:#fff;border:0;border-radius:.375rem}#status{margin-top:1rem}</style>
</head>
<body>
<h1>Set a new password</h1>
<form id="reset" data-endpoint="{{ $endpoint }}" data-token="{{ $token }}">
  <label>Email <input name="email" type="email" value="{{ $email }}" required autocomplete="username"></label>
  <label>New password (12+ characters) <input name="password" type="password" minlength="12" required autocomplete="new-password"></label>
  <label>Confirm password <input name="password_confirmation" type="password" minlength="12" required autocomplete="new-password"></label>
  <button type="submit">Save password</button>
</form>
<p id="status" role="status" aria-live="polite"></p>
<script>
// Minimal page until the Vue portal (Phase 8). Posts to this portal's own JSON API; text only, never HTML.
document.getElementById('reset').addEventListener('submit', async (event) => {
  event.preventDefault();
  const form = event.currentTarget, status = document.getElementById('status');
  const xsrf = decodeURIComponent((document.cookie.match(/(?:^|; )XSRF-TOKEN=([^;]*)/) || [])[1] || '');
  const body = Object.fromEntries(new FormData(form)); body.token = form.dataset.token;
  const response = await fetch(form.dataset.endpoint, {method: 'POST', credentials: 'same-origin',
    headers: {'Content-Type': 'application/json', 'Accept': 'application/json', 'X-XSRF-TOKEN': xsrf}, body: JSON.stringify(body)});
  const json = await response.json().catch(() => ({}));
  const errors = json.errors ? Object.values(json.errors).flat().join(' ') : '';
  status.textContent = (json.message || 'Request failed.') + (errors && errors !== json.message ? ' ' + errors : '');
  if (response.ok) form.hidden = true;
});
</script>
</body>
</html>
