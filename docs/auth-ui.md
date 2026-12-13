# Authentication UI preview

The public routes are `index.php?page=login` and `index.php?page=register`. Both use the shared public header, favicon, branding, footer and dedication. The owner-provided login reference guides the split layout; registration uses the same layout. No release version is assigned, so the footer does not invent one.

The forms validate required values, email syntax, an eight-character registration password and matching confirmation. The strength meter is illustrative, not a security guarantee. Password visibility controls are keyboard accessible. Remember me is a local checkbox only. Forgot password and valid form submissions explicitly report that the respective backend is unavailable. Fields have no submission names; controls remain disabled until JavaScript installs the submit handler. No credentials are sent, saved or logged by this implementation. No authentication, sessions, recovery, APIs or database integration are added.
