# Skunkworks Namibia

[www.skunkworksna.com](https://www.skunkworksna.com/) is the country website for Skunkworks Namibia. It covers six proposed launch services, developer resources, field notes and enquiries. Skunkworks Africa handles enquiries while the Namibia operation is in formation. The [Global Presence directory](https://www.skunkworks.africa/global-presence/?market=NAM) links the country operation to the Group.

## Development

Serve the published directory with `python3 -m http.server 8000 --directory docs`. Run the checks from the repository root.

```sh
sha256sum --check scripts/brand-assets.sha256
python3 scripts/check_site.py docs
```

CI also runs Chromium checks at 320, 768, 1024 and 1440 pixels in light and dark themes. To run them locally, install the versions of Playwright and axe-core listed in the website workflow, run `npx playwright install chromium`, then `node scripts/check_browser.mjs`.

## Brand and publishing

The global header and dialogs follow the [corporate homepage navigation at the pinned revision](https://github.com/skunkworks-africa/www/blob/0ce22a1cc803c640919d7886f5164ce4bb15a2ad/index.html) and its navigation CSS/JavaScript. `scripts/global-navigation.html` is the checked local snapshot: replace `{{root}}` with the relative path back to `docs/` when updating pages. Group links point to their canonical hosts; the logo and secondary navigation remain Namibia-specific. Shared semantic tokens drive monochrome surfaces and controls, with the approved focus colour reserved for keyboard accessibility. Theme selection persists on this site's own origin; unrelated domains do not share storage. The local breakpoint is 1120px to avoid cramped global controls. Update the snapshot, all public pages and browser tests together when corporate navigation changes. The separate enquiry service remains subject to its existing activation process.


Load the approved tokens and components before local layout styles. The tokens, components and cloud image come from the [pinned Skunkworks Design System revision](https://github.com/skunkworks-africa/brand/tree/b6526c5054cf21eda3d8eebcf4be963c507b61b0). The two transparent navigation marks are the official [corporate header assets](https://github.com/skunkworks-africa/www/tree/94af00ed5f346fdeeaa5282b60c74ca55413db4e/assets), copied from `logo-black-header.png` and `logo-white-header.png`. On a brand update, review the source, replace the local files, update the checksums and verify light and dark themes at mobile and desktop widths. [Brand guidance](https://brand.skunkworks.africa/)

GitHub Pages publishes `main` from `/docs`. `docs/CNAME` identifies the public host. If it changes, configure and verify the new Pages domain and HTTPS, then run `python3 scripts/configure_site.py https://<verified-host>` and check the sitemap, social previews and Group directory links. Relative links also support a local preview.

Edit the HTML in `docs/` and add new pages to `docs/sitemap.xml`. For a new field note, also link it from `docs/blog/index.html`. The separate [enquiry service](forms/README.md) has its own delivery acceptance and activation process.
