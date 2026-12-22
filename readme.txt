=== HUP - Optimiza y Carga Imágenes Ecommerce ===
Contributors: hazmeunapagina
Tags: woocommerce, product images, webp, image optimization, sku
Requires at least: 6.5
Tested up to: 7.2
Requires PHP: 8.2
Requires Plugins: woocommerce
Stable tag: 1.0.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Complete missing WooCommerce product images from one screen and optimize JPG/PNG images to WebP with backups, library tools and history.

== Description ==

Catalogs grow faster than photos, and heavy images slow down your store. HUP - Optimiza y Carga Imágenes Ecommerce lists every product without a usable main image so you can complete them in one screen, and converts your JPG and PNG images to WebP right on your server.

The interface is in Spanish (Chile).

= Grid of products without an image =

* Lists the products you can edit that have no main image, or whose image was deleted or is no longer an image.
* Filters by name or SKU, category, brand and status.
* Loads 12 products at a time by default, with a "Cargar más" button, so it stays fast on large catalogs. Each user can switch to 24 or 48 per page.

= Photo tray =

* Drop photos from your computer, use the upload button or pick them from the Media Library.
* Photos are uploaded to the Media Library with the standard WordPress uploader, two at a time.
* Drag a photo onto a product, or select it and press "Asignar aquí". You can also drop a single file straight onto a product.
* By default each photo waits on its product card until you confirm it (one by one or "Confirmar todas"), so you see exactly what you are about to save. Each user can switch to saving right away.
* Everything saved during the visit is listed under "Cargadas en esta sesión", with a link to the product and its own Undo button.

= SKU matching and bulk assignment =

* Name your files after the SKU (for example `TSHIRT-BL-01.jpg`) and the plugin suggests the product. It only suggests a match when the SKU identifies a single pending product.
* Assign the same photo to many products at once.
* Every assignment is reviewed before saving.

= Undo =

* Undo any assignment from the session list for 30 minutes, as long as nobody changed that product image afterwards. The photo stays in the Media Library.

= Default image =

* Show a default image to shoppers instead of the grey WooCommerce placeholder on every product without its own photo.
* Works on classic templates and on WooCommerce blocks (product image, product gallery).
* The product keeps its pending status until it gets its own photo: real photos always win.
* Preview which image any product will show before saving.

= Coverage summary =

* See how many filtered products have their own photo, a default image or the WooCommerce placeholder, and open each group.

= WebP optimization =

* Converts JPG and PNG images to WebP locally using GD or Imagick (optional AVIF copy when supported by your server).
* Bulk conversion runs in a background queue with pause, resume and cancel.
* Automatic conversion on upload is **off by default** until you enable it.
* Test quality on a single image before converting, compare file sizes, exclude specific images or filename patterns, and skip conversions that end up larger than the original.
* Keeps backups of original files in `uploads/hupci-originales` (enabled by default) so you can revert to JPG or PNG. If a backup fails to save, the original is not replaced.
* Rewrites old image URLs in post content, metadata and options when converting, and detects conflicts if the WebP Image Converter plugin is active.
* Works from the Media Library (format badge, filter, row action and bulk action) and via WP-CLI (`wp hupci webp`).

= Library tools and history =

* Measure library weight by format and image size (cached for 15 minutes).
* Disable unused image sizes, add custom sizes and adjust the maximum upload dimension (requires `manage_options`).
* Regenerate thumbnails in batches without deleting existing files.
* Run an integrity check for missing files, wrong MIME types, missing thumbnails and broken URL references, with one-click fixes when available.
* Find and remove orphan thumbnails and files from disabled sizes while skipping any filename referenced in content, metadata or options.
* View the activity history (conversions, reverts, repairs, cleanups and errors) and export it as CSV.

= Privacy and permissions =

* No external services: the plugin does not send data or images anywhere.
* Requires `manage_woocommerce` for the admin screen; each product also requires edit permission, uploads and optimization require `upload_files`, bulk/library tools require `edit_others_posts`, and image size changes require `manage_options`.

= For developers =

The plugin offers PHP and JavaScript hooks so add-ons can add sections, internal optimization tabs, product actions, tray sources, per-product default images, extra in-use file checks and custom history action labels, and reuse the assignment, undo, locking and optimization APIs.

== Installation ==

1. Install and activate WooCommerce.
2. Upload the plugin folder to `/wp-content/plugins/` or install it from the Plugins screen, then activate it.
3. Go to Products → HUP - Imágenes.

== Frequently Asked Questions ==

= Which products appear in the grid? =

Products you can edit whose main image is missing, was deleted or is not an image. The product gallery is not taken into account.

= Does the default image change my products? =

No. It only changes what shoppers see in the store. Products stay pending until you assign them their own photo.

= Does it work with product variations? =

The grid works with main products. In the store, a variation without its own image shows the default image of its parent product.

= Does the plugin convert existing images automatically? =

No. Conversion on upload is turned off by default, and bulk conversion only starts when you press the button.

= What happens to my original JPG or PNG files? =

When backups are enabled (the default), the plugin saves a copy in `uploads/hupci-originales` before replacing the file, so you can revert at any time. If the backup cannot be saved, conversion is aborted.

= Does it work alongside WebP Image Converter? =

If WebP Image Converter is active, the optimization module displays a warning and refuses to convert so both plugins do not process the same images.

= What happens when I uninstall the plugin? =

Its options, temporary data, per-image WebP metadata (`_hupci_*`) and history table are deleted. Assigned product images, converted WebP files and original backups in `uploads/hupci-originales` are kept so you never lose your photos.

== Screenshots ==

1. Grid of products without an image, with the photo tray and coverage summary.
2. Reviewing SKU matches before assigning.
3. Default image with a per-product preview.
4. WebP optimization with queue progress, quality preview and settings.
5. Library overview, image sizes, integrity check and history.

== Changelog ==

= 1.0.0 =
* First release.
