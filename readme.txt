=== HUP - Carga de Imágenes para WooCommerce ===
Contributors: hazmeunapagina
Tags: woocommerce, product images, bulk upload, sku, placeholder
Requires at least: 6.5
Tested up to: 7.2
Requires PHP: 8.2
Requires Plugins: woocommerce
Stable tag: 1.0.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Fill in the missing main images of your WooCommerce products from one screen: pending grid, photo tray, SKU matching and default images.

== Description ==

Catalogs grow faster than photos. HUP - Carga de Imágenes para WooCommerce lists every product that has no usable main image and lets you complete them in a single screen, without opening each product.

The interface is in Spanish (Chile).

= Grid of products without an image =

* Lists the products you can edit that have no main image, or whose image was deleted or is no longer an image.
* Filters by name or SKU, category, brand and status.
* Loads 24 products at a time, so it stays fast on large catalogs.

= Photo tray =

* Drop photos from your computer, use the upload button or pick them from the Media Library.
* Photos are uploaded to the Media Library with the standard WordPress uploader, two at a time.
* Drag a photo onto a product, or select it and press "Asignar aquí". You can also drop a single file straight onto a product.

= SKU matching and bulk assignment =

* Name your files after the SKU (for example `TSHIRT-BL-01.jpg`) and the plugin suggests the product. It only suggests a match when the SKU identifies a single pending product.
* Assign the same photo to many products at once.
* Every assignment is reviewed before saving.

= Undo =

* Undo an assignment for 30 minutes, as long as nobody changed that product image afterwards. The photo stays in the Media Library.

= Default images =

* Show a default image to shoppers instead of the grey WooCommerce placeholder, with rules by category (optionally including subcategories), brand or tag, plus a global image.
* The first matching rule wins and you choose the order.
* Works on classic templates and on WooCommerce blocks (product image, product gallery).
* The product keeps its pending status until it gets its own photo: real photos always win.
* Preview which image any product will show before saving.

= Coverage summary =

* See how many filtered products have their own photo, a default image or the WooCommerce placeholder, and open each group.

= Privacy and permissions =

* No external services: the plugin does not send data anywhere.
* Requires the `manage_woocommerce` capability; each product also requires permission to edit it, and uploads require `upload_files`.

= For developers =

The plugin offers PHP and JavaScript hooks so add-ons can add sections, product actions and tray sources, and reuse the assignment and undo logic from their own REST routes.

== Installation ==

1. Install and activate WooCommerce.
2. Upload the plugin folder to `/wp-content/plugins/` or install it from the Plugins screen, then activate it.
3. Go to Products → HUP - Carga de imágenes.

== Frequently Asked Questions ==

= Which products appear in the grid? =

Products you can edit whose main image is missing, was deleted or is not an image. The product gallery is not taken into account.

= Does the default image change my products? =

No. It only changes what shoppers see in the store. Products stay pending until you assign them their own photo.

= Does it work with product variations? =

The grid works with main products. In the store, a variation without its own image shows the default image of its parent product.

= What happens when I uninstall the plugin? =

Its settings and temporary data are deleted. Assigned images stay on your products and in the Media Library.

== Screenshots ==

1. Grid of products without an image, with the photo tray and coverage summary.
2. Reviewing SKU matches before assigning.
3. Default images with rules and a per-product preview.

== Changelog ==

= 1.0.0 =
* First release.
