# Public homepage UI

The public entry point is `/` (or `index.php?page=home`). The application dashboard is explicitly available at `index.php?page=dashboard`, including links in the shared application header. Other named routes remain unchanged. All URLs use the existing base-path helper, supporting public-root and subdirectory hosting.

The homepage has its own public header and page layout, shares branding, design tokens and footer, and includes feature links, the four-step workflow and About information. The dashboard illustration is server-rendered from independent fictional tasks; it does not load the application task fixtures, account details, APIs, or databases. Its example metrics are derived from those sample tasks. No release version is shown because one has not been assigned.

Login and Get started open an accessible notice explaining that authentication and registration are unavailable, with a link to the separate dashboard demo. If JavaScript is unavailable, both link to the visible preview notice. No authentication, registration, API calls, or storage are implemented.
