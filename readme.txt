=== WooCommerce AI Vision Auto-Publisher ===
Contributors: zipimport
Tags: woocommerce, ai, product, seo, image
Requires at least: 6.2
Requires PHP: 7.4
Requires Plugins: woocommerce
Stable tag: 2.9.2
License: GPLv2 or later

AI-assisted WooCommerce product creation, supplier media intake through WhatsApp Cloud API, supplier groups and Rank Math metadata integration.

== Version 2.9.2 ==
* Fixed supplier management submenu registration by registering all supplier pages alongside the publisher admin menu.
* Unified supplier page capabilities with the parent admin menu so administrators can see and open all supplier settings.


== Version 2.9.1 ==
* Added supplier directory and internal supplier groups linked to WooCommerce product categories.
* Added supplier WhatsApp Cloud API webhook endpoint with verification token and HMAC signature validation.
* Added registered-supplier-only inbound image intake, Meta media download, MIME validation, 15 MB limit and SHA-256 duplicate detection.
* Added supplier inbox and manual conversion of approved inbound images to WooCommerce draft products.
* Added encrypted storage for supplier WhatsApp access token and Meta App Secret using the existing secret store.
* Added initial Meta WABA status check and a fail-closed Groups API eligibility state; real group creation remains disabled until live Groups API eligibility is verified.
* Existing product creation, SEO, bulk import and content templates remain unchanged.

== Version 2.5.7 ==
* Fixed bulk URL import calls to private parsing and image-download methods.
* Fixed background job progress so failed URLs are counted and do not repeat indefinitely.
* Fixed URL imports to work without AI credentials, counted failed links, preserved cancellation, and completed empty-ready jobs.
* Fixed unchecked duplicate skipping and New API credential validation in bulk image analysis.
* Connected the bulk image upload, analysis, review and publishing controls.
* Connected the single-product URL import button and enforced publish capability checks.
* Fixed HTML escaping in bulk result rendering and aligned plugin version metadata.
* Fixed missing WooCommerce price normalization method used by the product creator.
* Corrected New API multimodal image payload to use OpenAI-compatible image_url data URIs.
* Added API HTTP status/error handling for authentication, quota/rate limits and service failures.
* Added validation for product/category IDs and uploaded image attachments.
* Added bulk image upload AJAX endpoint required by the bulk creator UI.
* Added real deterministic internal product links from published products in the same category; the AI is not allowed to invent links.
* Removed artificial 600-word requirement and [toc] request; no forced year is appended to SEO titles.
* Added a separate Rank Math meta description field for cosmetics content generation.
* Added one-time description backup and a Restore button.
* Added AES-256-GCM encryption for Gemini/New API credentials, with transparent migration of existing plaintext options.
* Blank API key fields now preserve existing keys and stored secrets are never printed back into the settings page.
* Integrated the existing image standardization pipeline when auto-optimize is enabled.
* Added sequential bulk SEO generation for product categories and improved AJAX error handling.
* Removed the broken AI category-image button/action because its handler was absent from the supplied archive. Manual category image upload remains available.

== Important upgrade note ==
For a stable dedicated encryption key, add this to wp-config.php before rotating WordPress salts:

define( 'WOO_AI_VISION_ENCRYPTION_KEY', 'REPLACE_WITH_A_LONG_RANDOM_SECRET_VALUE' );

Keep this key backed up securely and do not change it after credentials have been encrypted. If it is not defined, the plugin derives the encryption key from the WordPress AUTH salt; changing WordPress salts will make previously encrypted API credentials unreadable.

The first time an existing plaintext API credential is read after upgrade, the plugin attempts to migrate it to encrypted storage. Ensure PHP OpenSSL is enabled.

== Known limitations ==
* Category AI image generation is not implemented in the supplied source archive; only manual image upload is available.
* Image standardization places the image on a white square canvas and normalizes near-white pixels. It is not AI background removal.
* Rank Math's 600-word recommendation is not enforced. Product content should be useful and factually supported, not padded.
* The plugin writes Rank Math metadata only. Yoast integration is not included.
* The archive was syntax-checked, but live integration tests require a WordPress + WooCommerce staging site and valid provider credentials.
