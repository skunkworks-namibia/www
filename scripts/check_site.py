"""Check published routes, brand integration and search metadata without network access."""
import json
import re
from html.parser import HTMLParser
from pathlib import Path
from sys import argv
from urllib.parse import unquote, urljoin, urlsplit
from xml.etree import ElementTree


class Page(HTMLParser):
    def __init__(self):
        super().__init__()
        self.ids = set()
        self.targets = []
        self.stylesheets = []
        self.canonicals = []
        self.social = {}
        self.schemas = []
        self.headings = 0
        self.errors = []
        self.schema_text = None
        self.in_brand = False
        self.marks = {}

    def handle_starttag(self, tag, attributes):
        attrs = dict(attributes)
        if tag == "h1":
            self.headings += 1
        if tag == "img" and "alt" not in attrs:
            self.errors.append("Image needs alternative text")
        if tag == "style" or "style" in attrs:
            self.errors.append("Use the checked site stylesheets for presentation")
        if tag == "link":
            rel = attrs.get("rel", "").split()
            if "stylesheet" in rel:
                self.stylesheets.append(attrs.get("href", ""))
            if "canonical" in rel:
                self.canonicals.append(attrs.get("href"))
        if tag == "meta" and "property" in attrs:
            self.social[attrs["property"]] = attrs.get("content")
        if tag == "script" and attrs.get("type") == "application/ld+json":
            self.schema_text = []
        if tag == "a" and "sk-global-brand" in attrs.get("class", "").split():
            self.in_brand = True
        if self.in_brand and tag == "img":
            for theme in ("light", "dark"):
                if f"sk-{theme}-logo" in attrs.get("class", "").split():
                    self.marks[theme] = attrs.get("src", "")
        if "id" in attrs:
            if attrs["id"] in self.ids:
                self.errors.append("Duplicate id: " + attrs["id"])
            self.ids.add(attrs["id"])
        for key in ("href", "src"):
            if key in attrs:
                self.targets.append(attrs[key])
        if "srcset" in attrs:
            self.targets.extend(item.strip().split()[0] for item in attrs["srcset"].split(",") if item.strip())

    def handle_data(self, data):
        if self.schema_text is not None:
            self.schema_text.append(data)

    def handle_endtag(self, tag):
        if tag == "a":
            self.in_brand = False
        if tag == "script" and self.schema_text is not None:
            try:
                self.schemas.append(json.loads("".join(self.schema_text)))
            except ValueError:
                self.errors.append("Invalid JSON-LD")
            self.schema_text = None


def public_url(file, root, origin):
    path = file.relative_to(root).as_posix()
    return urljoin(origin, path.removesuffix("index.html") if file.name == "index.html" else path)


def check_page(file, page, root, origin):
    url = public_url(file, root, origin)
    if page.headings != 1 or "main" not in page.ids:
        page.errors.append("Expected one main heading and a main target")
    if page.canonicals != [url] or page.social.get("og:url") != url:
        page.errors.append("Canonical and Open Graph URL must match " + url)
    image = page.social.get("og:image", "")
    image_path = root / urlsplit(image).path.lstrip("/")
    if not image.startswith(origin) or not image_path.is_file():
        page.errors.append("Open Graph image must be a published asset on the country site")
    owners = {"WebPage": "isPartOf", "CollectionPage": "isPartOf", "Blog": "isPartOf",
              "BlogPosting": "publisher", "Service": "provider"}
    matching = [schema for schema in page.schemas if isinstance(schema, dict) and schema.get("url") == url]
    if not matching:
        page.errors.append("Missing JSON-LD for the canonical page")
    for schema in matching:
        role = owners.get(schema.get("@type"))
        if role and schema.get(role, {}).get("url") != origin:
            page.errors.append(f"JSON-LD {role} URL must match the country site")

    assets = root / "assets"
    expected = [assets / name for name in ("tokens.css", "components.css", "site.css", "brand-navigation.css")]
    if [(file.parent / href).resolve() for href in page.stylesheets] != expected:
        page.errors.append("Load local brand tokens, components, site styles and global navigation in order")
    depth = len(file.relative_to(root).parts) - 1
    prefix = "../" * depth if depth else "./"
    template = (root.parent / "scripts/global-navigation.html").read_text().replace("{{root}}", prefix)
    data = file.read_text()
    if template not in data:
        page.errors.append("Global header and dialogs must match the pinned navigation template")
    for script in ("theme-init.js", "brand-navigation.js"):
        if f'src="{prefix}assets/{script}"' not in data:
            page.errors.append(f"Missing global navigation dependency {script}")
    if 'aria-label="Namibia navigation"' not in data:
        page.errors.append("Preserve secondary Namibia navigation")
    for theme, name in (("light", "logo-black.png"), ("dark", "logo-white.png")):
        if (file.parent / page.marks.get(theme, "")).resolve() != assets / name:
            page.errors.append(f"Use the approved {theme}-theme header mark")


def check_palette(assets):
    css = re.sub(r"/\*.*?\*/", "", (assets / "site.css").read_text(), flags=re.S)
    tokens = set(re.findall(r"(--sk-[\w-]+)\s*:", (assets / "tokens.css").read_text()))
    unknown = set(re.findall(r"var\(\s*(--sk-[\w-]+)", css)) - tokens
    issues = [f"Undefined brand token {name}" for name in sorted(unknown)]
    if re.search(r"var\(\s*--sk-group-(?:ink-navy|skunk-blue)\s*\)", css):
        issues.append("Use neutral semantic colours for Namibia surfaces")
    if re.search(r"--sk-[\w-]+\s*:", css):
        issues.append("Local styles override a shared brand token")
    # Layout declarations may use transparent/currentColor or a colour from the pinned palette.
    for prop, value in re.findall(r"(?:^|[;{])\s*([\w-]+)\s*:\s*([^;}]+)", css, flags=re.M):
        if prop in {"color", "background", "background-color", "fill", "stroke", "outline", "box-shadow"} or prop.startswith(("border", "outline-")):
            words = re.sub(r"var\(\s*--sk-[\w-]+\s*\)", "", value)
            if re.search(r"#[\da-fA-F]{3,8}\b|\b(?:rgba?|hsla?|hwb|lab|lch|oklab|oklch|color)\s*\(", words):
                issues.append("Use brand colour tokens in " + prop)
            elif prop in {"color", "background", "background-color", "fill", "stroke"} or prop.endswith("-color"):
                if words.strip().lower() not in {"", "none", "transparent", "currentcolor", "inherit"}:
                    issues.append("Use brand colour tokens in " + prop)
    return issues


def check(root):
    origin = "https://" + (root / "CNAME").read_text().strip() + "/"
    pages = {}
    errors = check_palette(root / "assets")
    for file in sorted(root.rglob("*.html")):
        page = Page()
        page.feed(file.read_text())
        page.close()
        pages[file] = page
        check_page(file, page, root, origin)
        errors.extend(f"{file.relative_to(root)}: {issue}" for issue in page.errors)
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
    sitemap = [item.text for item in ElementTree.parse(root / "sitemap.xml").findall("{*}url/{*}loc")]
    if sorted(sitemap) != sorted(public_url(file, root, origin) for file in pages):
        errors.append("Sitemap must list each public page once at the canonical origin")
    if f"Sitemap: {origin}sitemap.xml" not in (root / "robots.txt").read_text().splitlines():
        errors.append("robots.txt must advertise the canonical sitemap")
    if not pages or errors:
        raise SystemExit("\n".join(errors) or "No HTML pages found")
    print(f"Checked {len(pages)} pages, brand styles and marks, links, metadata and sitemap.")


if __name__ == "__main__":
    check(Path(argv[1] if len(argv) > 1 else "docs").resolve())
