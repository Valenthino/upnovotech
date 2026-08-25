#!/usr/bin/env python3
"""Convertit les sources Markdown du blog Up Novo Tech en blocs Gutenberg.

Chaque fichier de `content/blog/*.md` contient un en-tete `---` (metadonnees)
puis un corps dans un Markdown restreint. Le script produit
`exports/blog-bundle.json`, consomme par `tools/publish-posts.php` cote
WordPress pour creer ou mettre a jour les articles.

Usage : python3 tools/build_posts.py
"""

from __future__ import annotations

import json
import os
import re
import sys

ROOT = os.path.dirname(os.path.dirname(os.path.abspath(__file__)))
SRC_DIR = os.path.join(ROOT, "content", "blog")
OUT_FILE = os.path.join(ROOT, "exports", "blog-bundle.json")

LIST_FIELDS = {"tags", "faq"}


def esc(text: str) -> str:
    """Echappe le texte brut comme le fait le corpus existant du blog."""
    text = text.replace("&", "&amp;")
    text = text.replace("<", "&lt;").replace(">", "&gt;")
    text = text.replace('"', "&quot;")
    text = text.replace("'", "&#039;")
    return text


def inline(text: str) -> str:
    """Traite le balisage inline : liens, gras, code."""
    placeholders: list[str] = []

    def stash(html: str) -> str:
        placeholders.append(html)
        return "\x00%d\x00" % (len(placeholders) - 1)

    def link(match: re.Match) -> str:
        label, url = match.group(1), match.group(2)
        external = not url.startswith("https://upnovotech.com") and url.startswith("http")
        attrs = ' target="_blank" rel="noopener"' if external else ""
        return stash('<a href="%s"%s>%s</a>' % (url, attrs, inline(label)))

    text = re.sub(r"\[([^\]]+)\]\(([^)]+)\)", link, text)
    text = re.sub(r"\*\*([^*]+)\*\*", lambda m: stash("<strong>%s</strong>" % inline(m.group(1))), text)
    text = re.sub(r"`([^`]+)`", lambda m: stash("<code>%s</code>" % esc(m.group(1))), text)

    text = esc(text)
    for index, html in enumerate(placeholders):
        text = text.replace("\x00%d\x00" % index, html)
    return text


def block(name: str, html: str, attrs: dict | None = None) -> str:
    opening = "<!-- wp:%s %s -->" % (name, json.dumps(attrs, ensure_ascii=False, separators=(",", ":"))) if attrs else "<!-- wp:%s -->" % name
    return "%s%s<!-- /wp:%s -->" % (opening, html, name)


def figure(meta: dict) -> str:
    image_id = int(meta["image"])
    html = (
        '<figure class="wp-block-image size-large upn-figure">'
        '<img src="%s" alt="%s" class="wp-image-%d" loading="lazy" decoding="async" />'
        "<figcaption class=\"wp-element-caption\">%s</figcaption></figure>"
    ) % (meta["image_url"], esc(meta["alt"]), image_id, inline(meta["caption"]))
    return block(
        "image",
        html,
        {"id": image_id, "sizeSlug": "large", "linkDestination": "none", "className": "upn-figure"},
    )


def table(rows: list[list[str]]) -> str:
    head = rows[0]
    body = rows[1:]
    head_html = "<thead><tr>%s</tr></thead>" % "".join("<th>%s</th>" % inline(c) for c in head)
    body_html = "<tbody>%s</tbody>" % "".join(
        "<tr>%s</tr>" % "".join("<td>%s</td>" % inline(c) for c in row) for row in body
    )
    html = (
        '<figure class="wp-block-table is-style-stripes"><table class="has-fixed-layout">%s%s</table></figure>'
        % (head_html, body_html)
    )
    return block("table", html, {"className": "is-style-stripes"})


def faq_block(slug: str, faq: list[dict]) -> str:
    """Bloc FAQ de Yoast : il alimente le schema FAQPage lu par Google et les LLM."""
    questions = []
    sections = []
    for index, item in enumerate(faq, start=1):
        anchor = "faq-question-%s-%d" % (slug, index)
        question = esc(item["q"])
        answer = esc(item["a"])
        questions.append({"id": anchor, "jsonQuestion": question, "jsonAnswer": answer})
        sections.append(
            '<div class="schema-faq-section" id="%s"><strong class="schema-faq-question">%s</strong> '
            '<p class="schema-faq-answer">%s</p></div>' % (anchor, question, answer)
        )
    html = '<div class="schema-faq wp-block-yoast-faq-block">%s</div>' % "".join(sections)
    return block("yoast/faq-block", html, {"questions": questions})


def render_body(body: str, meta: dict) -> tuple[str, list[dict]]:
    blocks: list[str] = []
    faq: list[dict] = []
    pending_list: list[str] = []
    pending_table: list[list[str]] = []
    faq_slot: list[int | None] = [None]
    paragraphs = 0
    image_placed = False

    def flush() -> None:
        nonlocal pending_list, pending_table
        if pending_list:
            items = "".join(block("list-item", "<li>%s</li>" % item) for item in pending_list)
            blocks.append(block("list", '<ul class="wp-block-list">%s</ul>' % items))
            pending_list = []
        if pending_table:
            blocks.append(table(pending_table))
            pending_table = []

    for raw in body.split("\n"):
        line = raw.strip()
        if not line:
            flush()
            continue

        if line.startswith("|"):
            cells = [c.strip() for c in line.strip("|").split("|")]
            if all(set(c) <= set("-: ") for c in cells):
                continue
            pending_table.append(cells)
            continue

        if line.startswith("- "):
            pending_list.append(inline(line[2:].strip()))
            continue

        flush()

        if line.startswith("### "):
            blocks.append(block("heading", '<h3 class="wp-block-heading">%s</h3>' % inline(line[4:]), {"level": 3}))
        elif line.startswith("## "):
            blocks.append(block("heading", '<h2 class="wp-block-heading">%s</h2>' % inline(line[3:])))
        elif line.startswith("> "):
            blocks.append(
                block("paragraph", '<p class="upn-callout">%s</p>' % inline(line[2:]), {"className": "upn-callout"})
            )
        elif line.startswith("?? "):
            faq.append({"q": line[3:].strip(), "a": ""})
            if faq_slot[0] is None:
                faq_slot[0] = len(blocks)
        elif faq and not faq[-1]["a"]:
            faq[-1]["a"] = re.sub(r"\[([^\]]+)\]\([^)]+\)", r"\1", line)
        else:
            blocks.append(block("paragraph", "<p>%s</p>" % inline(line)))
            paragraphs += 1
            # L'illustration suit le chapeau, comme dans le reste du blog.
            if paragraphs == 2 and not image_placed and meta.get("image"):
                blocks.insert(len(blocks) - 1, figure(meta))
                image_placed = True

    flush()

    if faq:
        missing = [item["q"] for item in faq if not item["a"]]
        if missing:
            raise SystemExit("%s : question FAQ sans reponse -> %s" % (meta["slug"], missing))
        blocks.insert(faq_slot[0], faq_block(meta["slug"], faq))
        blocks.insert(faq_slot[0], block("heading", '<h2 class="wp-block-heading">Questions fr&eacute;quentes</h2>'))

    return "\n\n".join(blocks), faq


def parse(path: str) -> dict:
    with open(path, encoding="utf-8") as handle:
        raw = handle.read()

    match = re.match(r"^---\n(.*?)\n---\n(.*)$", raw, re.S)
    if not match:
        raise SystemExit("En-tete manquant dans %s" % path)

    meta: dict = {}
    for line in match.group(1).split("\n"):
        if not line.strip():
            continue
        key, _, value = line.partition(":")
        key = key.strip()
        value = value.strip()
        meta[key] = [v.strip() for v in value.split(",") if v.strip()] if key in LIST_FIELDS else value

    required = ["slug", "title", "date", "category", "excerpt", "focus", "seo_title", "metadesc", "image", "alt", "caption"]
    missing = [key for key in required if not meta.get(key)]
    if missing:
        raise SystemExit("%s : champs manquants %s" % (os.path.basename(path), missing))

    meta.setdefault("image_url", IMAGES[str(meta["image"])])
    content, faq = render_body(match.group(2), meta)
    meta["content"] = content
    meta["faq"] = faq
    meta["tags"] = meta.get("tags", [])
    return meta


# Images de la mediatheque utilisables comme illustration d'article.
IMAGES = {
    "427": "https://upnovotech.com/wp-content/uploads/2026/08/upnovo-computers-editorial-v1.png",
    "163": "https://upnovotech.com/wp-content/uploads/upnovo-assets/hero-premium-v2.png",
    "22": "https://upnovotech.com/wp-content/uploads/upnovo-assets/our-laptops-ouagadougou.png",
    "307": "https://upnovotech.com/wp-content/uploads/upnovo-catalog/home-hero-device-lineup.webp",
    "1507": "https://upnovotech.com/wp-content/uploads/2026/08/upnovo-banner-gamme.webp",
    "289": "https://upnovotech.com/wp-content/uploads/upnovo-catalog/smart-watch-hero.webp",
    "295": "https://upnovotech.com/wp-content/uploads/upnovo-catalog/earbuds-hero.webp",
    "301": "https://upnovotech.com/wp-content/uploads/upnovo-catalog/projector-hero.webp",
    "285": "https://upnovotech.com/wp-content/uploads/upnovo-catalog/air-fryer-hero.webp",
    "409": "https://upnovotech.com/wp-content/uploads/upnovo-products/upnovo-lunettes-intelligentes.jpg",
    "407": "https://upnovotech.com/wp-content/uploads/upnovo-products/upnovo-casque-integral-hero.jpg",
    "408": "https://upnovotech.com/wp-content/uploads/upnovo-products/upnovo-casque-modulable.jpg",
    "23": "https://upnovotech.com/wp-content/uploads/2026/08/afb85edf-a1cd-4c6f-9de6-fc55b6bd1269.png",
    "24": "https://upnovotech.com/wp-content/uploads/2026/08/b826c457-0f26-4868-bdc6-cc75e2220f17.webp",
    "25": "https://upnovotech.com/wp-content/uploads/2026/08/0fbff1db-cfb6-4e54-8828-d9903196dbc3.jpg",
    "26": "https://upnovotech.com/wp-content/uploads/2026/08/3418ffb2-9bc5-455d-bfaf-f4f16266e794.png",
    "1482": "https://upnovotech.com/wp-content/uploads/2026/08/img_9168.jpeg",
    "1483": "https://upnovotech.com/wp-content/uploads/2026/08/img_9170.jpeg",
    "1481": "https://upnovotech.com/wp-content/uploads/2026/08/img_9169.jpeg",
}


# Slugs des articles deja publies sur le blog, releves sur le site.
# Regenerer avec : wp post list --post_type=post --field=post_name
PUBLISHED_SLUGS = {
    line.strip()
    for line in open(os.path.join(ROOT, "content", "published-slugs.txt"), encoding="utf-8")
    if line.strip()
}


# Pages et rubriques boutique auxquelles les articles peuvent renvoyer.
KNOWN_PATHS = {
    "/blog/", "/boutique/", "/a-propos/", "/contact/", "/faq/", "/retours-garantie/",
    "/livraison-paiement/", "/conditions-vente/", "/confidentialite/",
    "/product-category/ordinateurs-reconditionnes/", "/product-category/iphone-reconditionnes/",
}


# Le blog suit une taxonomie a deux niveaux : ces categories racines servent de
# silos et ne portent aucun article. Les articles vont toujours dans une feuille.
SILO_CATEGORIES = {
    "Acheter sans se tromper",
    "Batterie et entretien",
    "Culture numérique",
    "Gadgets et maison",
    "Ordinateurs",
    "Ouagadougou pratique",
    "Téléphones et iPhone",
}


def check_categories(posts: list[dict]) -> None:
    """Refuse un article range directement dans une categorie racine."""
    fautifs = [
        "%s -> %s" % (post["slug"], post["category"])
        for post in posts
        if post["category"] in SILO_CATEGORIES
    ]
    if fautifs:
        raise SystemExit(
            "Categories racines interdites (ranger dans une feuille) :\n  "
            + "\n  ".join(fautifs)
        )


def check_internal_links(posts: list[dict]) -> None:
    """Verifie que chaque lien interne pointe vers un article ou une page qui existe."""
    known = PUBLISHED_SLUGS | {post["slug"] for post in posts}
    broken: list[str] = []

    for post in posts:
        for url in re.findall(r'href="(https://upnovotech\.com[^"]*)"', post["content"]):
            path = url[len("https://upnovotech.com"):]
            match = re.fullmatch(r"/blog/([^/]+)/", path)
            if match:
                if match.group(1) not in known:
                    broken.append("%s -> %s" % (post["slug"], path))
            elif path not in KNOWN_PATHS:
                broken.append("%s -> %s" % (post["slug"], path))

    if broken:
        raise SystemExit("Liens internes cassés :\n  " + "\n  ".join(broken))


def main() -> int:
    # README.md est l'index genere du dossier, pas un article.
    paths = sorted(
        os.path.join(SRC_DIR, name)
        for name in os.listdir(SRC_DIR)
        if name.endswith(".md") and name != "README.md"
    )
    posts = [parse(path) for path in paths]

    slugs = [post["slug"] for post in posts]
    duplicates = {slug for slug in slugs if slugs.count(slug) > 1}
    if duplicates:
        raise SystemExit("Slugs en double : %s" % sorted(duplicates))

    dates = [post["date"] for post in posts]
    clashes = {date for date in dates if dates.count(date) > 1}
    if clashes:
        raise SystemExit("Dates en double : %s" % sorted(clashes))

    check_categories(posts)
    check_internal_links(posts)

    os.makedirs(os.path.dirname(OUT_FILE), exist_ok=True)
    with open(OUT_FILE, "w", encoding="utf-8") as handle:
        json.dump({"posts": posts}, handle, ensure_ascii=False, indent=1)

    print("%d articles -> %s" % (len(posts), os.path.relpath(OUT_FILE, ROOT)))
    for post in posts:
        print("  %s  %-58s %6d car." % (post["date"][:10], post["slug"][:58], len(post["content"])))
    return 0


if __name__ == "__main__":
    sys.exit(main())
