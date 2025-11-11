"""
Web Scraping Pipeline for Product Catalog Enrichment
Enhanced 60K+ SKU catalog using Python web scraping
"""

import requests
from bs4 import BeautifulSoup
import json
import time
import logging
from typing import Dict, List, Optional
from urllib.parse import urljoin, urlparse
import re
from concurrent.futures import ThreadPoolExecutor, as_completed
import boto3
from datetime import datetime

# Configure logging
logging.basicConfig(level=logging.INFO)
logger = logging.getLogger(__name__)


class ProductEnrichmentScraper:
    """
    Web scraper for enriching product catalog data
    Scrapes product specifications, images, and descriptions
    """

    def __init__(self, s3_bucket: str = 'inventory-data-lake-production'):
        self.s3_bucket = s3_bucket
        self.s3_client = boto3.client('s3')
        self.session = requests.Session()
        self.session.headers.update({
            'User-Agent': 'Inventory Trading Platform Product Enrichment Bot/1.0'
        })

        # Target sources for joinery products
        self.sources = [
            'https://www.supplier1.com.au',
            'https://www.supplier2.com.au',
            'https://www.joinery-materials.com.au',
        ]

    def scrape_product_details(self, sku: str, search_query: str) -> Dict:
        """
        Scrape product details from multiple sources

        Args:
            sku: Product SKU
            search_query: Product search terms

        Returns:
            Enriched product data
        """
        logger.info(f"Scraping details for SKU: {sku}")

        enriched_data = {
            'sku': sku,
            'search_query': search_query,
            'scraped_at': datetime.now().isoformat(),
            'sources': [],
            'specifications': {},
            'descriptions': [],
            'images': [],
            'pricing_data': [],
            'availability': {}
        }

        for source_url in self.sources:
            try:
                data = self._scrape_single_source(source_url, search_query)
                if data:
                    enriched_data['sources'].append(source_url)
                    self._merge_scraped_data(enriched_data, data)

            except Exception as e:
                logger.error(f"Error scraping {source_url}: {str(e)}")
                continue

        return enriched_data

    def _scrape_single_source(self, base_url: str, search_query: str) -> Optional[Dict]:
        """
        Scrape a single source website
        """
        search_url = f"{base_url}/search?q={search_query.replace(' ', '+')}"

        try:
            response = self.session.get(search_url, timeout=10)
            response.raise_for_status()

            soup = BeautifulSoup(response.content, 'html.parser')

            # Extract product information
            product_data = {
                'title': self._extract_title(soup),
                'description': self._extract_description(soup),
                'specifications': self._extract_specifications(soup),
                'price': self._extract_price(soup),
                'images': self._extract_images(soup, base_url),
                'availability': self._extract_availability(soup)
            }

            return product_data

        except requests.RequestException as e:
            logger.warning(f"Request failed for {base_url}: {str(e)}")
            return None

    def _extract_title(self, soup: BeautifulSoup) -> str:
        """Extract product title"""
        title_tags = soup.find_all(['h1', 'h2'], class_=re.compile('product|title', re.I))
        if title_tags:
            return title_tags[0].get_text(strip=True)
        return ""

    def _extract_description(self, soup: BeautifulSoup) -> str:
        """Extract product description"""
        desc_div = soup.find('div', class_=re.compile('description|details', re.I))
        if desc_div:
            return desc_div.get_text(strip=True)
        return ""

    def _extract_specifications(self, soup: BeautifulSoup) -> Dict:
        """Extract technical specifications"""
        specs = {}

        # Look for specification tables
        spec_tables = soup.find_all('table', class_=re.compile('spec|specification', re.I))

        for table in spec_tables:
            rows = table.find_all('tr')
            for row in rows:
                cells = row.find_all(['td', 'th'])
                if len(cells) >= 2:
                    key = cells[0].get_text(strip=True)
                    value = cells[1].get_text(strip=True)
                    specs[key] = value

        return specs

    def _extract_price(self, soup: BeautifulSoup) -> Optional[float]:
        """Extract product price"""
        price_elements = soup.find_all(class_=re.compile('price', re.I))

        for elem in price_elements:
            text = elem.get_text(strip=True)
            # Extract numeric price
            match = re.search(r'[\$]?(\d+(?:,\d{3})*(?:\.\d{2})?)', text)
            if match:
                price_str = match.group(1).replace(',', '')
                return float(price_str)

        return None

    def _extract_images(self, soup: BeautifulSoup, base_url: str) -> List[str]:
        """Extract product images"""
        images = []

        img_tags = soup.find_all('img', class_=re.compile('product', re.I))

        for img in img_tags[:5]:  # Limit to 5 images
            src = img.get('src') or img.get('data-src')
            if src:
                full_url = urljoin(base_url, src)
                images.append(full_url)

        return images

    def _extract_availability(self, soup: BeautifulSoup) -> Dict:
        """Extract availability information"""
        availability = {
            'in_stock': False,
            'quantity': None,
            'lead_time': None
        }

        stock_elem = soup.find(class_=re.compile('stock|availability', re.I))
        if stock_elem:
            text = stock_elem.get_text(strip=True).lower()
            availability['in_stock'] = 'in stock' in text or 'available' in text

            # Extract quantity if present
            qty_match = re.search(r'(\d+)\s*(?:available|in stock)', text)
            if qty_match:
                availability['quantity'] = int(qty_match.group(1))

        return availability

    def _merge_scraped_data(self, target: Dict, source: Dict):
        """Merge scraped data from multiple sources"""
        # Merge descriptions
        if source.get('description'):
            target['descriptions'].append(source['description'])

        # Merge specifications
        if source.get('specifications'):
            target['specifications'].update(source['specifications'])

        # Merge images
        if source.get('images'):
            target['images'].extend(source['images'])

        # Add pricing data
        if source.get('price'):
            target['pricing_data'].append({
                'price': source['price'],
                'scraped_at': datetime.now().isoformat()
            })

    def enrich_catalog_batch(self, products: List[Dict], max_workers: int = 10) -> List[Dict]:
        """
        Enrich multiple products in parallel

        Args:
            products: List of products with SKU and search queries
            max_workers: Number of parallel workers

        Returns:
            List of enriched product data
        """
        logger.info(f"Enriching {len(products)} products with {max_workers} workers")

        enriched_products = []

        with ThreadPoolExecutor(max_workers=max_workers) as executor:
            future_to_product = {
                executor.submit(
                    self.scrape_product_details,
                    product['sku'],
                    product['search_query']
                ): product
                for product in products
            }

            for future in as_completed(future_to_product):
                try:
                    enriched_data = future.result()
                    enriched_products.append(enriched_data)

                    # Save to S3
                    self._save_to_s3(enriched_data)

                except Exception as e:
                    product = future_to_product[future]
                    logger.error(f"Error enriching {product['sku']}: {str(e)}")

        logger.info(f"Enrichment complete: {len(enriched_products)} products processed")
        return enriched_products

    def _save_to_s3(self, data: Dict):
        """Save enriched data to S3"""
        key = f"enriched-products/{data['sku']}/{datetime.now().strftime('%Y%m%d')}.json"

        try:
            self.s3_client.put_object(
                Bucket=self.s3_bucket,
                Key=key,
                Body=json.dumps(data, indent=2),
                ContentType='application/json'
            )
            logger.info(f"Saved enriched data to s3://{self.s3_bucket}/{key}")
        except Exception as e:
            logger.error(f"Failed to save to S3: {str(e)}")


def lambda_handler(event, context):
    """
    AWS Lambda handler for scheduled scraping jobs
    """
    scraper = ProductEnrichmentScraper()

    # Get products to enrich from event
    products = event.get('products', [])

    if not products:
        logger.warning("No products provided for enrichment")
        return {
            'statusCode': 400,
            'body': json.dumps({'error': 'No products provided'})
        }

    # Enrich products
    enriched = scraper.enrich_catalog_batch(products)

    return {
        'statusCode': 200,
        'body': json.dumps({
            'success': True,
            'products_enriched': len(enriched),
            'timestamp': datetime.now().isoformat()
        })
    }


if __name__ == "__main__":
    # Example usage
    scraper = ProductEnrichmentScraper()

    sample_products = [
        {
            'sku': 'SKU-89234',
            'search_query': 'Tasmanian Oak Finger Joint Board 2400x600x18mm'
        },
        {
            'sku': 'SKU-45671',
            'search_query': 'Blum Clip Top Blumotion Hinges 110 degree'
        },
        {
            'sku': 'SKU-12098',
            'search_query': 'MDF Board moisture resistant 2440x1220x16mm'
        }
    ]

    enriched_products = scraper.enrich_catalog_batch(sample_products, max_workers=3)

    print(f"\nEnriched {len(enriched_products)} products")
    for product in enriched_products:
        print(f"\nSKU: {product['sku']}")
        print(f"Sources: {len(product['sources'])}")
        print(f"Specifications: {len(product['specifications'])}")
        print(f"Images: {len(product['images'])}")
