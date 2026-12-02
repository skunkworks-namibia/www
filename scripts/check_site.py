from html.parser import HTMLParser
from pathlib import Path
from sys import argv
from urllib.parse import unquote, urlsplit


class Page(HTMLParser):
    def __init__(self):
        super().__init__()
        self.ids = set()
        self.targets = []
        self.headings = 0
        self.errors = []

    def handle_starttag(self, tag, attributes):
        attrs = dict(attributes)
        if tag == "h1":
            self.headings += 1
        if tag == "img" and "alt" not in attrs:
            self.errors.append("Image needs alternative text")
        if "id" in attrs:
            if attrs["id"] in self.ids:
                self.errors.append("Duplicate id: " + attrs["id"])
            self.ids.add(attrs["id"])
        for key in ("href", "src", "srcset"):
            if key in attrs:
                self.targets.append(attrs[key])


def check(root):
    pages = {}
    errors = []
    for file in sorted(root.rglob("*.html")):
        page = Page()
        page.feed(file.read_text())
        pages[file] = page
        if page.headings != 1:
            page.errors.append("Expected one main heading")
        errors.extend(f"{file.name}: {issue}" for issue in page.errors)
    for file, page in pages.items():
        for link in page.targets:
            target = urlsplit(link)
            if target.scheme or target.netloc:
                continue
            local = (file.parent / unquote(target.path)).resolve() if target.path else file
            if local.is_dir():
                local /= "index.html"
            if not local.is_relative_to(root) or not local.is_file():
                errors.append(f"{file.relative_to(root)}: missing {link}")
            elif target.fragment and local in pages and target.fragment not in pages[local].ids:
                errors.append(f"{file.relative_to(root)}: missing anchor {link}")
    if not pages or errors:
        raise SystemExit("\n".join(errors) or "No HTML pages found")
    print(f"Checked {len(pages)} pages, local assets, links, anchors and main headings.")


if __name__ == "__main__":
    check(Path(argv[1] if len(argv) > 1 else "docs").resolve())
