import json
import os
import re
import time
from pathlib import Path
from urllib.parse import parse_qs, urlencode, urljoin, urlparse, urlunparse

from bs4 import BeautifulSoup

try:
    import cloudscraper
    SESSION = cloudscraper.create_scraper(
        browser={"browser": "chrome", "platform": "windows", "mobile": False}
    )
except ImportError:
    import requests
    SESSION = requests.Session()

HEADERS = {
    "User-Agent": (
        "Mozilla/5.0 (Windows NT 10.0; Win64; x64) "
        "AppleWebKit/537.36 (KHTML, like Gecko) "
        "Chrome/131.0.0.0 Safari/537.36"
    ),
    "Accept-Language": "en-IN,en;q=0.9",
}

PRICE_RE = re.compile(r"₹\s*([\d,]+(?:\.\d{1,2})?)")


def parse_price_value(text: str) -> int | None:
    if not text:
        return None
    match = PRICE_RE.search(text)
    if not match:
        digits = re.sub(r"[^\d]", "", text)
        return int(digits) if digits else None
    return int(float(match.group(1).replace(",", "")))


def format_inr(amount: int) -> str:
    return f"₹{amount:,}"


def sanitize_filename(name: str) -> str:
    cleaned = re.sub(r'[<>:"/\\|?*]', "", name).strip()
    cleaned = re.sub(r"\s+", " ", cleaned)
    return cleaned[:180]


def build_page_url(base_url: str, page: int) -> str:
    if page <= 1:
        return base_url
    parsed = urlparse(base_url)
    query = parse_qs(parsed.query)
    query["page"] = [str(page)]
    new_query = urlencode(query, doseq=True)
    return urlunparse(parsed._replace(query=new_query))


def extract_best_image(tag, base_url: str) -> str:
    if not tag:
        return ""
    for attr in ("data-src", "data-lazy-src", "data-original", "data-zoom-image", "src"):
        val = (tag.get(attr) or "").strip()
        if val and not val.startswith("data:") and not val.lower().endswith(".svg"):
            return urljoin(base_url, val)
    srcset = (tag.get("srcset") or "").strip()
    if srcset:
        first_url = srcset.split(",")[0].strip().split(" ")[0]
        if first_url and not first_url.startswith("data:"):
            return urljoin(base_url, first_url)
    return ""


def extract_prices_from_block(block) -> tuple[int | None, int | None]:
    """Return (current_price, mrp_price) as integers."""
    old_el = block.select_one(
        ".price-old, del, s, .old-price, .mrp-price, .regular-price"
    )
    new_el = block.select_one(
        ".price-new, ins, .special-price, .sale-price, .current-price"
    )

    old_val = parse_price_value(old_el.get_text(" ", strip=True)) if old_el else None
    new_val = parse_price_value(new_el.get_text(" ", strip=True)) if new_el else None

    if new_val and old_val:
        return min(new_val, old_val), max(new_val, old_val)

    price_container = block.select_one(".price, .product-price, .price-box") or block
    all_matches = [
        int(float(m.replace(",", "")))
        for m in PRICE_RE.findall(price_container.get_text(" ", strip=True))
    ]
    unique_sorted = sorted({p for p in all_matches if p > 0})

    if len(unique_sorted) >= 2:
        return unique_sorted[-2], unique_sorted[-1]
    if len(unique_sorted) == 1:
        return unique_sorted[0], unique_sorted[0]
    return None, None


def scrape_listing_cards(soup: BeautifulSoup, base_url: str) -> list[dict]:
    main_area = (
        soup.select_one(
            "#content, main, .site-content, .products-grid, .wd-products, #product-category"
        )
        or soup
    )

    card_selectors = [
        ".product-wrapper",
        ".product-grid-item",
        ".product-item-container",
        ".product-layout",
        ".product-thumb",
        "div.product",
    ]

    cards = []
    for selector in card_selectors:
        found = main_area.select(selector)
        if found:
            cards = found
            break

    products = []
    seen_names = set()

    for card in cards:
        if card.find_parent(["header", "nav", "footer"]):
            continue

        title_el = card.select_one(
            "h3 a, h4 a, h2 a, .product-title a, .wd-entities-title a, .caption a, .name a, a[title]"
        )
        if not title_el:
            continue

        name = title_el.get_text(" ", strip=True) or (title_el.get("title") or "").strip()
        if not name or name.lower() in seen_names:
            continue

        current_price, mrp_price = extract_prices_from_block(card)
        if current_price is None:
            continue

        img_el = card.select_one("img")
        img_url = extract_best_image(img_el, base_url)
        product_url = urljoin(base_url, title_el.get("href", ""))

        seen_names.add(name.lower())
        products.append(
            {
                "name": name,
                "img_url": img_url,
                "current_price": format_inr(current_price),
                "numeric_current_price": current_price,
                "mrp_price": format_inr(mrp_price or current_price),
                "numeric_mrp_price": mrp_price or current_price,
                "product_url": product_url,
            }
        )

    return products


def scrape_single_product(soup: BeautifulSoup, base_url: str) -> list[dict]:
    name_el = soup.select_one("h1.product_title, h1.title-product, #content h1, h1")
    name = name_el.get_text(" ", strip=True) if name_el else ""

    ld_price = None
    ld_image = ""
    for script in soup.select('script[type="application/ld+json"]'):
        try:
            data = json.loads(script.string or "")
            items = data if isinstance(data, list) else [data]
            for item in items:
                if item.get("@type") == "Product":
                    name = name or item.get("name", "")
                    img = item.get("image", "")
                    ld_image = img[0] if isinstance(img, list) and img else str(img)
                    offers = item.get("offers", {})
                    if isinstance(offers, list) and offers:
                        offers = offers[0]
                    if isinstance(offers, dict) and offers.get("price"):
                        ld_price = int(float(str(offers["price"]).replace(",", "")))
        except Exception:
            continue

    if not name:
        return []

    content = soup.select_one("#content, main, .product-info, body") or soup
    current_price, mrp_price = extract_prices_from_block(content)
    if current_price is None and ld_price is not None:
        current_price = ld_price
        mrp_price = mrp_price or ld_price
    if current_price is None:
        return []

    og_img = soup.select_one('meta[property="og:image"]')
    img_el = soup.select_one(
        ".product-image img, .thumbnails img, #image, .woocommerce-product-gallery img"
    )
    img_url = (
        extract_best_image(img_el, base_url)
        or (og_img.get("content", "").strip() if og_img else "")
        or ld_image
    )

    return [
        {
            "name": name,
            "img_url": urljoin(base_url, img_url) if img_url else "",
            "current_price": format_inr(current_price),
            "numeric_current_price": current_price,
            "mrp_price": format_inr(mrp_price or current_price),
            "numeric_mrp_price": mrp_price or current_price,
            "product_url": base_url,
        }
    ]


def download_image(img_url: str, save_dir: Path, product_name: str) -> str:
    if not img_url:
        return ""

    parsed_path = urlparse(img_url).path
    ext = os.path.splitext(parsed_path)[1].lower()
    if ext not in {".webp", ".jpg", ".jpeg", ".png"}:
        ext = ".webp"

    filename = f"{sanitize_filename(product_name)}{ext}"
    save_dir.mkdir(parents=True, exist_ok=True)
    file_path = save_dir / filename

    try:
        resp = SESSION.get(img_url, headers=HEADERS, timeout=20)
        resp.raise_for_status()
        file_path.write_bytes(resp.content)
        return file_path.as_posix()
    except Exception as err:
        print(f"  [!] Image download failed for '{product_name}': {err}")
        return img_url


def export_json(products: list[dict], json_path: Path) -> None:
    output = [
        {
            "id": idx,
            "name": p["name"],
            "img": p["img_path"],
            "img_url": p["img_url"],
            "current_price": p["current_price"],
            "numeric_current_price": p["numeric_current_price"],
            "mrp_price": p["mrp_price"],
            "numeric_mrp_price": p["numeric_mrp_price"],
            "product_url": p["product_url"],
        }
        for idx, p in enumerate(products, start=1)
    ]

    with json_path.open("w", encoding="utf-8") as f:
        json.dump(output, f, indent=2, ensure_ascii=False)


def main():
    url = input("Enter MDComputers URL: ").strip()
    category = input("Category folder name (e.g. CPU, GPU, RAM) [GPU]: ").strip() or "GPU"
    pages_input = input("How many pages to fetch? [1]: ").strip() or "1"
    download_imgs = input("Download images locally? (y/n) [y]: ").strip().lower() != "n"

    total_pages = max(1, int(pages_input))
    prefix = re.sub(r"[^a-z0-9_]", "", category.lower()) or "products"
    img_dir = Path("src") / "Images" / category

    all_products = []
    seen = set()

    for page in range(1, total_pages + 1):
        page_url = build_page_url(url, page)
        print(f"\nFetching page {page}: {page_url}")

        resp = SESSION.get(page_url, headers=HEADERS, timeout=25)
        if resp.status_code != 200:
            print(f"[!] HTTP {resp.status_code} on {page_url}. Stopping.")
            break

        soup = BeautifulSoup(resp.text, "html.parser")
        page_products = scrape_listing_cards(soup, page_url)

        if not page_products and page == 1:
            page_products = scrape_single_product(soup, page_url)

        if not page_products:
            print("No products found on this page. Stopping.")
            break

        new_count = 0
        for item in page_products:
            key = item["name"].lower()
            if key in seen:
                continue
            seen.add(key)

            if download_imgs:
                item["img_path"] = download_image(item["img_url"], img_dir, item["name"])
            else:
                item["img_path"] = item["img_url"]

            all_products.append(item)
            new_count += 1
            print(
                f"  + {item['name']} | Price: {item['current_price']} | MRP: {item['mrp_price']}"
            )

        if new_count == 0:
            break
        if page < total_pages:
            time.sleep(1.5)

    if not all_products:
        print("\nNo products extracted. If the site returned a Cloudflare challenge, try Playwright.")
        return

    json_file = Path(f"{prefix}_products.json")
    export_json(all_products, json_file)

    print(f"\nDone! Saved {len(all_products)} products to {json_file}")
    if download_imgs:
        print(f"Images saved in: {img_dir}")


if __name__ == "__main__":
    main()
