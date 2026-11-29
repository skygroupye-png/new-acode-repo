# Supplier Hub implementation audit — 2.9.1

## Source baseline
- Input archive: `woo-ai-vision-publisher.zip`
- Main plugin header was `2.9.0` while `readme.txt` stable tag was `2.5.7`.
- New package version: `2.9.1` (readme stable tag aligned).

## Added
- `includes/supplier-hub.php`
- Supplier directory with unique normalized phone numbers.
- WordPress-only supplier groups linked to WooCommerce product categories.
- Supplier group membership records.
- WhatsApp Cloud API webhook GET verification and POST HMAC-SHA256 validation.
- Encrypted storage for access token and Meta App Secret using existing `Woo_AI_Vision_Secrets`.
- Incoming messages accepted only from registered active suppliers.
- Meta media retrieval using bearer authorization; images restricted to JPEG/PNG/WebP and 15 MB.
- SHA-256 duplicate image detection.
- Supplier inbox with manual draft-product creation.
- Product draft creation only; no auto-publishing and no price/stock changes.
- WABA status read and fail-closed preliminary eligibility status for Groups API.

## Deliberately not enabled yet
- Actual Meta Groups API create/send/manage operations. The initial check does not prove the number's live Groups API capability. No group is created as a side effect of checking eligibility.
- Automated AI extraction from incoming supplier captions, multi-image product-session assembly, automatic category assignment, and supplier-facing reply workflows.
- Full group lifecycle webhook synchronization.

## Security notes
- The webhook POST rejects requests if Meta App Secret is not configured or the signature is invalid.
- Unknown/unregistered senders are stored as unregistered and their media is not downloaded.
- Access token and app secret are not rendered back into the settings form.
- All admin mutations require capability checks and nonces.
- Draft products are hidden from catalog visibility pending review.

## Validation performed
- PHP syntax lint run on all PHP files in the archive.
- Live WordPress/WooCommerce integration, Meta webhook handshake, Graph API calls, media download, database migrations, and UI behavior were not executable in this isolated archive review. Test on staging before production activation.
