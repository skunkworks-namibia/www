"""Set the verified site origin and switch enquiry links after mail acceptance."""
import argparse
import re
from pathlib import Path
from urllib.parse import urlsplit
from xml.etree import ElementTree


def configure(root, url, enable_forms):
    url = url.rstrip("/")
    dest = urlsplit(url)
    if dest.scheme != "https" or not dest.netloc or dest.username or dest.password or dest.query or dest.fragment:
        raise ValueError("Supply an HTTPS site base URL")
    tree = ElementTree.parse(root / "sitemap.xml")
    first = tree.find("{*}url/{*}loc").text.rstrip("/")
    for path in [*root.rglob("*.html"), root / "robots.txt", root / "sitemap.xml"]:
        data = path.read_text().replace(first + "/", url + "/")
        if enable_forms and path.parent.parent == root / "services":
            data = re.sub(r'href="[^"]+">Discuss this service</a>',
                          f'href="https://forms.skunkworks.na/?topic={path.parent.name}">Discuss this service</a>', data)
        if enable_forms and path == root / "enquiries/index.html":
            data = data.replace('href="https://skunkworks.africa/#contact">Contact the Skunkworks Africa team',
                                'href="https://forms.skunkworks.na/">Open the Namibia enquiry form')
        path.write_text(data)


if __name__ == "__main__":
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("site_url")
    parser.add_argument("--enable-forms", action="store_true")
    args = parser.parse_args()
    configure(Path("docs"), args.site_url, args.enable_forms)
