# Smoke test MySQL lokal — migrasi indeks performa

Tanggal: 2026-12-08T17:24:17Z
Server: MySQL 9.5.0 lokal (database uji sekali pakai nabe_smoke, port 3310)

$ php artisan migrate:fresh --seed
  Database\Seeders\CustomerSeeder .................................... RUNNING  
  Database\Seeders\CustomerSeeder .................................. 0 ms DONE  


$ php artisan db:seed
  Database\Seeders\CustomerSeeder .................................. 0 ms DONE  

cabang	menu	slot
4	320	96

$ php artisan migrate:rollback
  2026_11_08_104905_create_branches_table ........................ 1.11ms DONE


$ php artisan migrate
  2026_12_08_000002_add_performance_indexes ..................... 31.08ms DONE


$ php artisan migrate:rollback (kedua)
  2026_11_08_104905_create_branches_table ........................ 1.09ms DONE


$ php artisan migrate (kedua)
  2026_12_08_000002_add_performance_indexes ..................... 34.36ms DONE


HASIL: seluruh siklus bersih tanpa error 1553.
