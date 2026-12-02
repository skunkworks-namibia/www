# Skunkworks Namibia

Corporate services, developer resources and the technical blog share one static site. The website uses the Skunkworks Group colour tokens, master logos and cloud-readiness image. The assets are stored locally so the site can render without a third-party font or image service.

## Local preview

Run `python3 -m http.server 8000 --directory docs` and visit `http://localhost:8000/`. Run `python3 scripts/check_site.py docs` to check page structure, link targets and local images.

## Publishing

Configure GitHub Pages to deploy from `main` and `/docs`. Keep links relative so the same files work at a GitHub Pages project path and at the future corporate hostname. The private preview is at https://scaling-disco-w9mvvok.pages.github.io/ and requires repository access. The website currently routes enquiries to Skunkworks Africa.

For the custom domain, verify control of `skunkworks.na` for the organisation. Configure `www.skunkworks.na` in Pages and use the account's Pages hostname for the DNS CNAME. Verify HTTPS, redirects and certificate coverage before making the address canonical. Run `python3 scripts/configure_site.py https://www.skunkworks.na` at public cutover. After both form destinations pass delivery testing, run the same command with `--enable-forms`. Then publish the canonical sitemap, submit it in Google Search Console and add the Namibia store link once its checkout or quotation journey is verified.

## Editorial changes

Edit the relevant HTML in `docs/`. For a new blog article, add the article directory and a link in `docs/blog/index.html`. Check the result on a small screen and in light and dark modes. The developer section currently provides integration guidance. Create a separate API repository when a defined integration has an owner, contract and access model.
