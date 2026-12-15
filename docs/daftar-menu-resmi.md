# Daftar Menu Resmi Nabe Coffee

Sumber: Folder Google Drive MENU NABE (MENU 1.jpg dan Menu 2.jpg), diunduh 3 Des 2026.

k = ribu rupiah. Tanda - berarti varian tidak tercantum pada gambar menu. Harga Espresso Based mengikuti format Hot/Ice Regular dan Ice Large sesuai header gambar.

Kolom `Harga sistem (Rp)` adalah harga basis untuk kolom `price` pada tabel `menus`: harga Regular bila ada dua ukuran; untuk Espresso Based yang hanya tercantum sebagai Hot/Ice tanpa ukuran Regular eksplisit, angka pertama dipakai. Perbedaan harga Hot/Ice, Large, dan varian Chicken/Beef tetap disimpan utuh pada kolom `Harga pada gambar` agar tidak hilang saat implementasi seeder.

## Revisi 15 Des 2026 (issue #116)

Berdasarkan review daftar menu resmi bersama pihak Nabe Coffee, daftar aktif kini berjumlah **60 menu** (data seeder: `database/seeders/data/official_menus.php`). Tabel di bawah tetap memuat 80 baris sumber agar penomoran `No` mudah ditelusuri; kolom terakhir menunjukkan status tiap menu setelah revisi.

- **20 menu dihapus** karena sudah tidak dijual: Pandan Fumi (6), Sakuberry (7), Midnight Berry (8), Little Joy (19), In Bloom (20), Dancing Queen (21), Peachpop (22), Kumo Latte (25), Additional Syrup (30), Bright & Bitter (31), Ocean Pineapple (32), Laguna (33), Red Velvet (Flavored Latte) (40), Indigo (41), Javantee (50), Mango Juice (53), Soursop Juice (54), Gyoza (72), Tofu Crispy (73), dan Chick'n Shrimp Rolls (80).
- **4 menu dibatasi cakupan cabangnya**: Croffle (70), Katsudon (61), dan Lemongrass Tea (44) hanya tersedia di Nabe Coffee Soragan; Yakimeshi (55) hanya di Nabe Coffee Soragan & Nabe Coffee Demangan. Menu aktif lainnya tersedia di semua cabang.
- **3 item menunggu foto susulan dari pihak Nabe Coffee** (tidak diganti foto stok/placeholder): Yakitori (58, belum ada foto, tampil dengan wadah netral logo Nabe), Mixed Berry Smoothies (51, foto saat ini perlu diganti), dan Snack Platter (75, foto saat ini perlu diganti). Foto Mixed Berry Smoothies dan Snack Platter yang ada dipertahankan sementara sampai foto susulan diterima.
- **Poin 22 (Red Velvet / Flavored Latte) selesai sesuai keputusan PM**: Red Velvet (Flavored Latte) (40) dihapus dari daftar resmi, sedangkan Red Velvet (38, Frappe / Ice Blended, Rp28.000) dipertahankan dengan foto `images/menu-drive/red-velvet-latte.jpg` (ralat PM: foto yang benar adalah yang sebelumnya terpasang di Flavored Latte, bukan `red-velvet-frape.jpg`).

| No | Kategori gambar | Kategori sistem | Nama menu | Deskripsi pada gambar | Harga pada gambar | Harga sistem (Rp) | Nama file foto Drive terdekat | Status revisi 15 Des 2026 (issue #116) |
|---:|---|---|---|---|---|---:|---|---|
| 1 | Signature Coffee | coffee | Ramu |  | R 27000 / L 32000 | 27000 | RAMU | Aktif — semua cabang |
| 2 | Signature Coffee | coffee | Better Than Ever |  | R 27000 / L 32000 | 27000 | BTE | Aktif — semua cabang |
| 3 | Signature Coffee | coffee | Pescano |  | 26000 | 26000 | PESCANO | Aktif — semua cabang |
| 4 | Signature Coffee | coffee | Caramel Macchiato |  | R 26000 / L 32000 | 26000 | MACHIATO | Aktif — semua cabang |
| 5 | Signature Coffee | coffee | Nabe Spiced Latte | Milk, Ground Cinnamon, Nutmeg | R 26000 / L 32000 | 26000 | NSL | Aktif — semua cabang |
| 6 | Signature Coffee | coffee | Pandan Fumi | Pandan Coffee w/ Coffee Jelly | R 26000 / L 32000 | 26000 | PANDAN-FUMI | Dihapus — tidak lagi dijual |
| 7 | Signature Coffee | coffee | Sakuberry | Raspberry, Sakura, Housemade Soda | R 26000 | 26000 | SAKUBERRY | Dihapus — tidak lagi dijual |
| 8 | Signature Coffee | coffee | Midnight Berry | Americano, Berry Burst | R 26000 | 26000 | MIDNIGHT-BERRY | Dihapus — tidak lagi dijual |
| 9 | Signature Coffee | coffee | Vocalatte | Creamy Avocado Coffee | R 27000 | 27000 | VOCALATTEe | Aktif — semua cabang |
| 10 | Signature Non Coffee | non_coffee | Green Midori |  | 26000 | 26000 | GREEN-MIDORI | Aktif — semua cabang |
| 11 | Signature Non Coffee | non_coffee | Choconut |  | 26000 | 26000 | COCONUT | Aktif — semua cabang |
| 12 | Signature Non Coffee | non_coffee | Pink Sunset |  | 26000 | 26000 | PINK-SUNSET | Aktif — semua cabang |
| 13 | Signature Non Coffee | non_coffee | Morgano | Fruity Yakult Drink | 26000 | 26000 | MORGANO | Aktif — semua cabang |
| 14 | Eskopsu | coffee | Eskopsu Nabe |  | R 20000 / L 24000 | 20000 | ESKOPSU / NABE | Aktif — semua cabang |
| 15 | Eskopsu | coffee | Eskopsu Honey |  | R 20000 / L 24000 | 20000 | HONEY | Aktif — semua cabang |
| 16 | Eskopsu | coffee | Eskopsu Aren |  | R 20000 / L 24000 | 20000 | AREN | Aktif — semua cabang |
| 17 | Eskopsu | coffee | Eskopsu Salted Caramel |  | R 20000 / L 24000 | 20000 | SALTED CARAMEL | Aktif — semua cabang |
| 18 | Coffee Mocktail (Cold Brew Based) | coffee | Burgundy Red |  | 30000 | 30000 | BURGUNDY-RED | Aktif — semua cabang |
| 19 | Coffee Mocktail (Cold Brew Based) | coffee | Little Joy |  | 30000 | 30000 | LITTLE-JOY | Dihapus — tidak lagi dijual |
| 20 | Coffee Mocktail (Cold Brew Based) | coffee | In Bloom |  | 30000 | 30000 | IN-BLOOM | Dihapus — tidak lagi dijual |
| 21 | Coffee Mocktail (Cold Brew Based) | coffee | Dancing Queen | Cold Brew, Pineapple, Puree, Tonic Water | 30000 | 30000 | DANCING-QUEEN | Dihapus — tidak lagi dijual |
| 22 | Coffee Mocktail (Cold Brew Based) | coffee | Peachpop | Cold brew, Peach, Sparkling Soda | 30000 | 30000 | PEACH-POP | Dihapus — tidak lagi dijual |
| 23 | Espresso Based (100% Arabica) | coffee | Cappuccino |  | Hot/Ice R 22000 / 24000; Ice L 28000 | 22000 | CAPPUCINNO | Aktif — semua cabang |
| 24 | Espresso Based (100% Arabica) | coffee | Coffee Latte |  | Hot/Ice R 22000 / 24000; Ice L 28000 | 22000 | COFFEE-LATTEE | Aktif — semua cabang |
| 25 | Espresso Based (100% Arabica) | coffee | Kumo Latte | Smooth and Airy as The Clouds | Ice L 20000 | 20000 | KUMO-LATTE | Dihapus — tidak lagi dijual |
| 26 | Espresso Based (100% Arabica) | coffee | Affogato |  | Hot 20000 | 20000 | AFFOGATO | Aktif — semua cabang |
| 27 | Espresso Based (100% Arabica) | coffee | Cafe Mocha |  | Hot/Ice R 24000 / 26000; Ice L 32000 | 24000 | CAFE-MOCHA / CAFE-MOCA | Aktif — semua cabang |
| 28 | Espresso Based (100% Arabica) | coffee | Americano / Long Black |  | Hot/Ice R 20000 / 20000; Ice L 24000 | 20000 | AMERICANO | Aktif — semua cabang |
| 29 | Espresso Based (100% Arabica) | coffee | Espresso |  | 18000 | 18000 | ESPRESSO | Aktif — semua cabang |
| 30 | Espresso Based (100% Arabica) | coffee | Additional Syrup | Vanilla / Rose / Sakura | 4000 | 4000 |  | Dihapus — tidak lagi dijual |
| 31 | Sparkling | non_coffee | Bright & Bitter | Housemade Soda, Raspberry and Lemon Slice | 26000 | 26000 | BRIGHT-n-BITTER | Dihapus — tidak lagi dijual |
| 32 | Sparkling | non_coffee | Ocean Pineapple | Housemade Soda, Pineapple Extract, Citrus Flavor | 26000 | 26000 | ocean-pineapples | Dihapus — tidak lagi dijual |
| 33 | Sparkling | non_coffee | Laguna | Housemade Soda, Citrus, Yakult | 26000 | 26000 | LAGUNA | Dihapus — tidak lagi dijual |
| 34 | Frappe (Ice Blended) | non_coffee | Caramel Creme |  | 28000 | 28000 | CARaMEL-FRAPEE | Aktif — semua cabang |
| 35 | Frappe (Ice Blended) | non_coffee | Matcha Frappe |  | 28000 | 28000 | MATCHA | Aktif — semua cabang |
| 36 | Frappe (Ice Blended) | non_coffee | Choconut Frappe |  | 28000 | 28000 | CHOCONUT-FRAPEE | Aktif — semua cabang |
| 37 | Frappe (Ice Blended) | non_coffee | Vanilla Creme |  | 28000 | 28000 | Vanilla-Creme | Aktif — semua cabang |
| 38 | Frappe (Ice Blended) | non_coffee | Red Velvet |  | 28000 | 28000 | RED-VELVET | Aktif — semua cabang (foto `red-velvet-latte.jpg`, ralat PM poin 22) |
| 39 | Flavored Latte (Non Coffee) | non_coffee | Matcha (Flavored Latte) |  | Hot/Ice R 24000 / 26000; Ice L 31000 | 24000 | MATCHA | Aktif — semua cabang |
| 40 | Flavored Latte (Non Coffee) | non_coffee | Red Velvet (Flavored Latte) |  | Hot/Ice R 24000 / 26000; Ice L 31000 | 24000 | RED-VELVET | Dihapus — keputusan PM poin 22 (issue #116); fotonya dipakai Red Velvet (38) |
| 41 | Tea | non_coffee | Indigo | Black Tea, Blueberry, Mint | R 28000 | 28000 |  | Dihapus — tidak lagi dijual |
| 42 | Tea | non_coffee | Black Tea |  | R 18000 / L 22000 | 18000 | BLACK-TEA | Aktif — semua cabang |
| 43 | Tea | non_coffee | Lemon Tea |  | R 21000 / L 25000 | 21000 | LEMON-TEA | Aktif — semua cabang |
| 44 | Tea | non_coffee | Lemongrass Tea |  | R 21000 / L 25000 | 21000 |  | Aktif — hanya Nabe Coffee Soragan |
| 45 | Tea | non_coffee | Lychee Tea |  | R 22000 / L 26000 | 22000 | LCYEE-TEA | Aktif — semua cabang |
| 46 | Tea | non_coffee | Cheese Tea |  | R 22000 / L 26000 | 22000 | CHEESE-TEA | Aktif — semua cabang |
| 47 | Tea | non_coffee | Thai Tea |  | R 22000 / L 26000 | 22000 | THAITEA | Aktif — semua cabang |
| 48 | Tea | non_coffee | Peach Tea |  | R 22000 / L 26000 | 22000 | PEACH-TEA | Aktif — semua cabang |
| 49 | Tea | non_coffee | Strawberry Tea |  | R 22000 / L 26000 | 22000 | STRAWBERRY-TEA | Aktif — semua cabang |
| 50 | Tea | non_coffee | Javantee |  | R 22000 / L 26000 | 22000 | JAVANTEE | Dihapus — tidak lagi dijual |
| 51 | Juice | non_coffee | Mixed Berry Smoothies |  | 28000 | 28000 | BERRY-MARRY | Aktif — semua cabang |
| 52 | Juice | non_coffee | Pink Power |  | 28000 | 28000 | PINK-POWER | Aktif — semua cabang |
| 53 | Juice | non_coffee | Mango Juice |  | 26000 | 26000 | JUS-MANGGA | Dihapus — tidak lagi dijual |
| 54 | Juice | non_coffee | Soursop Juice |  | 26000 | 26000 | JUS-SIRSAK | Dihapus — tidak lagi dijual |
| 55 | Main Course | heavy_meal | Yakimeshi | Japanese-style Fried Rice, Vegetables, and Beef Slice | 29000 | 29000 | YAKIMESHI | Aktif — hanya Nabe Coffee Soragan & Demangan |
| 56 | Main Course | heavy_meal | Katsu Sambal Matah | Crispy Chicken Katsu, Scramble Egg and Sambal Matah | 34000 | 34000 | KATSU-SAMBAL-MATAH | Aktif — semua cabang |
| 57 | Main Course | heavy_meal | Chicken Katsu Curry Rice | Japanese-style Curry Rice Topped with Crispy Chicken Katsu | 34000 | 34000 | KATSU-CURRY / KATSU-CURRY-RICE | Aktif — semua cabang |
| 58 | Main Course | heavy_meal | Yakitori | Karaage, Glazed in Sweet and Savory Sauce | 30000 | 30000 |  | Aktif — semua cabang |
| 59 | Main Course | heavy_meal | Yakiniku | Beef Slice, Glaze in Sweet and Savory Sauce | 35000 | 35000 | YAKINIKU | Aktif — semua cabang |
| 60 | Main Course | heavy_meal | Rice Bowl Sambal Matah (Chicken/Beef) | Varian Chicken/Beef | Chicken 32000 / Beef 35000 | 32000 | CHICKEN-SAMBAL-MATAH | Aktif — semua cabang |
| 61 | Main Course | heavy_meal | Katsudon | Chicken Katsu, Beaten Egg, and Savory Sauce | 34000 | 34000 | KATSUDON | Aktif — hanya Nabe Coffee Soragan |
| 62 | Main Course | heavy_meal | Rice Bowl Mentai (Chicken/Beef) | Varian Chicken/Beef | Chicken 32000 / Beef 35000 | 32000 | MENTAI | Aktif — semua cabang |
| 63 | Main Course | heavy_meal | Rice Bowl Blackpepper (Chicken/Beef) | Varian Chicken/Beef | Chicken 30000 / Beef 35000 | 30000 | BLACKPEPPER | Aktif — semua cabang |
| 64 | Main Course | heavy_meal | Taichan Nabe | Grilled Chicken Skewers with Spices, Chili Sauce, and Lime | 28000 | 28000 | TAICHAN / TAICHAN-NABE | Aktif — semua cabang |
| 65 | Main Course | heavy_meal | Rice Bowl Chicken Thai Basil | Savory Minced Chicken & Fresh Basil with Rice, Egg, and Special Sauce | 32000 | 32000 | THAI-BASIL | Aktif — semua cabang |
| 66 | Pasta | heavy_meal | Aglio e Olio | Spaghetti Pasta with Garlic Oil, Chili and Beef Shortplate | 28000 | 28000 | AGLIO-E-OLIO | Aktif — semua cabang |
| 67 | Pasta | heavy_meal | Spaghetti Creamy Mushroom | Spaghetti Pasta with Creamy Sauce, Beef Shortplate and Cheese | 28000 | 28000 | CREAMY-MUSHROOM | Aktif — semua cabang |
| 68 | Salad | heavy_meal | Chicken Salad | Chicken Karaage, Fresh Greens, Croutons, and Honey Mustard | 22000 | 22000 | SALAD | Aktif — semua cabang |
| 69 | Salad | heavy_meal | Vegetable Chicken Wrap | Chicken Karaage Wrap, Fresh Greens and Tangy Honey Mustard | 25000 | 25000 | WRAP | Aktif — semua cabang |
| 70 | Light Bites | snack | Croffle | Caramel / Honey / Choco | 25000 | 25000 | Croffle-Caramel / Croffle-Coklat / Croffle-Honey | Aktif — hanya Nabe Coffee Soragan |
| 71 | Light Bites | snack | Aci Agemono | Crispy and Chewy Tapioca Balls with Sweet and Spicy Sauce | 22000 | 22000 | ACI-AGEMONO | Aktif — semua cabang |
| 72 | Light Bites | snack | Gyoza | Japanese-Style Gyoza with Savory Filling | 27000 | 27000 | GYOZA | Dihapus — tidak lagi dijual |
| 73 | Light Bites | snack | Tofu Crispy | Crispy Tofu with Chili Soy Sauce | 20000 | 20000 | TOFU-CRISPY | Dihapus — tidak lagi dijual |
| 74 | Light Bites | snack | Onion Ring | Crispy Onion Rings and Savory Seasoning | 22000 | 22000 | ONION-RINGS | Aktif — semua cabang |
| 75 | Light Bites | snack | Snack Platter | Crispy French Fries, Tofu Crispy and Ebi Fry | 28000 | 28000 | SNACK-PLATTER / SNAKC-PLATTER-KUSUMA | Aktif — semua cabang |
| 76 | Light Bites | snack | Cassava | Golden Cassava and Spicy Balado | 22000 | 22000 | CASSAVA | Aktif — semua cabang |
| 77 | Light Bites | snack | Chicken Bites | Crispy Bite-sized Chicken Karaage Pieces | 25000 | 25000 | CHICKEN-BITES | Aktif — semua cabang |
| 78 | Light Bites | snack | Batter Coated French Fries | Crispy French Fries and Salty Flavor | 20000 | 20000 | FRENCH-FRIES | Aktif — semua cabang |
| 79 | Light Bites | snack | Ribcorn | Grilled Corn Ribs and Secret Sauce | 22000 | 22000 | CORN-RIBS | Aktif — semua cabang |
| 80 | Light Bites | snack | Chick'n Shrimp Rolls | Crispy Rolls With Minced Chicken & Shrimp, Full of Flavor | 26000 | 26000 |  | Dihapus — tidak lagi dijual |

## Cara memakai file ini

- Satu baris = satu record awal untuk `MenuSeeder`; jangan membagi varian R/L menjadi menu terpisah kecuali skema harga varian memang ditambahkan.
- Kolom `Nama file foto Drive terdekat` hanya kandidat pemetaan nama dari folder `KEBUTUHAN OSCAR`; kecocokan visual wajib diverifikasi sebelum file diunduh/dipakai.
- Bila nama foto kosong, foto menu belum dapat dipastikan dari inventaris Drive dan tidak boleh diganti foto stok generik.
- Harga sistem hanya interpretasi basis untuk skema saat ini yang mempunyai satu kolom `price`; tampilkan perbedaan varian dari kolom harga gambar bila UI kelak mendukung varian.
