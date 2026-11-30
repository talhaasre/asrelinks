# Security

If you find a security problem, please do not open a public issue. Use
GitHub's private "Report a vulnerability" button on the Security tab of this
repository instead. You'll get a reply as soon as possible.

## How the app protects itself

- Uploaded images are checked by their content (not their name), saved with a
  random name, kept outside the web root when the host allows it, and served
  only through `media.php` with a sandbox Content-Security-Policy.
- Every admin form carries a CSRF token. Sign-in is limited to 5 failed tries
  per IP in 15 minutes. Passwords are stored with `password_hash()`.
- Buttons on a link page go through `/<slug>/go/<id>`, which looks the
  destination up in the database, so the redirect can't be abused as an open
  redirect. Only `http(s)`, `mailto:` and `tel:` links are accepted.
- Public pages send a strict Content-Security-Policy with a per-request nonce.
- Visitor IPs are kept for one day only (for flood protection), and old stats
  are deleted after the period set in Settings.
