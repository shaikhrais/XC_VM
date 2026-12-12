# XC_VM demo details

This demo runs on a Windows PC in a dedicated Ubuntu 24.04 WSL 2 distribution named `XC-VM`. The panel is called **XC_VM IPTV** and uses English and the `America/New_York` time zone. It was built from commit `46673dad5d` with local installation adjustments.

## Open the demo

1. On the host PC, run **IPTV.cmd** from the desktop for local access or **IPTV Remote.cmd** for Tailscale access. Keep the PC awake and the launcher open.
2. Run **IPTV Login.cmd** under the original Windows account to view the administrator username and password. The password is stored locally using Windows account encryption.
3. Sign in at the full admin link opened by the launcher. For another device, connect to the same authorized Tailscale network and use the full private link shown by the remote launcher.

These shortcuts are specific to the demo PC. The repository does not contain the live credentials or a public demo account.

## Addresses

| Use | URL pattern |
| --- | --- |
| Local admin | `http://127.0.0.1:18080/<admin-code>/login` |
| Remote admin | `http://<tailscale-ip>:18080/<admin-code>/login` |
| Player server | `http://<tailscale-ip>:18080` |

The base URL can return **404 Not Found** in a browser. Use the full admin path for the dashboard. IPTV apps require separate subscriber credentials and configured streams.

## Verification

A fresh administrator sign-in reached the dashboard with HTTP 200. Playback and access from a second device have not been verified. The first-run setup is complete.
