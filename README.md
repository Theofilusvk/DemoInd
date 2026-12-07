# DemoInd

Platform pemandu upload, validasi struktur folder, dan generator skrip deploy untuk membantu developer pemula menayangkan proyek web dengan terstruktur.

## Fitur Utama

- **Master Stack Dinamis & Admin Panel (`/admin/stacks`)**: Kelola stack teknologi, panduan susunan folder (`stack_folder_guides`), dan aturan validasi (`stack_rules`) langsung dari antarmuka admin.
- **5 Stack Bawaan Aktif**:
  - `laravel` — Laravel (PHP 8.3 / Composer)
  - `static-html` — Static HTML (Nginx)
  - `nodejs` — Node.js (Express / API + PM2)
  - `vue` — Vue (Vite SPA)
  - `react` — React (Vite SPA)
- **Download Template Folder (`.zip`)**: Endpoint `GET /api/stacks/{stack}/template` membuat kerangka folder siap pakai beserta `README-DEMOIN.txt` yang langsung lolos validasi.
- **Upload & Validasi Arsip `.zip`**: Ekstraksi via `ZipArchive` dan pemeriksaan otomatis file wajib, folder wajib, file/folder terlarang (`.env`, `vendor/`, `node_modules/`), dan batas ukuran maksimal 50 MB.
- **Manajemen Environment Variables**: Preset env per stack, mode aplikasi **dengan / tanpa database**, input `DB_PASSWORD` opsional, variabel custom tambahan, dan penyamaran nilai *secret*.
- **Generator Skrip & Panduan Deploy (`VPS` & `Shared Hosting`)**: Menghasilkan skrip bash `.sh` siap jalankan dari stub (`resources/deploy-templates/*.stub`), panduan langkah demi langkah dalam format Markdown `.md`, riwayat rilis versi, *rollback*, dan log deployment.

## Prasyarat

- PHP `^8.3` dengan ekstensi `pdo_mysql`, `zip` (`ZipArchive`), `mbstring`
- Composer `^2.x`
- Node.js `^20.x` & npm
- MySQL / MariaDB

## Instalasi Lokal

1. Masuk ke folder aplikasi Laravel + Vue:
   ```powershell
   cd demoind
   ```
2. Pasang dependensi backend & frontend:
   ```powershell
   composer install
   npm install
   ```
3. Salin `.env.example` menjadi `.env` lalu sesuaikan koneksi MySQL dan `APP_URL`:
   ```env
   APP_NAME=DemoInd
   APP_URL=http://localhost:8001

   DB_CONNECTION=mysql
   DB_HOST=127.0.0.1
   DB_PORT=3306
   DB_DATABASE=demoind
   DB_USERNAME=root
   DB_PASSWORD=
   ```
4. Buat key aplikasi, jalankan migrasi, dan isi data awal (akun demo + 5 stack):
   ```powershell
   php artisan key:generate
   php artisan migrate
   php artisan db:seed
   ```
5. Jalankan server pengembangan (2 terminal):
   ```powershell
   # Terminal 1
   php artisan serve --port=8001

   # Terminal 2
   npm run dev
   ```
6. Buka `http://127.0.0.1:8001` di browser.

## Akun Demo Hasil Seeder

| Role | Email | Password | Akses |
| :--- | :--- | :--- | :--- |
| **Admin** | `admin@demoind.test` | `admin123` | Dashboard + Panel Admin Stack (`/admin/stacks`) |
| **User** | `theo@demoind.test` | `password123` | Dashboard Submission & Deployment (`/app`) |

## Ringkasan Endpoint REST API (`/api`)

- **Auth (Sanctum)**: `POST /auth/register`, `POST /auth/login`, `GET /auth/me`, `POST /auth/logout`
- **Stacks & Template**:
  - `GET|POST|PUT|DELETE /stacks`
  - `GET /stacks/{stack}/template` (download `.zip` skeleton)
  - `GET|POST /stacks/{stack}/folder-guides`, `PUT|DELETE /folder-guides/{id}`
  - `GET|POST /stacks/{stack}/rules`, `PUT|DELETE /rules/{id}`
- **Applications & Env Vars** (`auth:sanctum`):
  - `GET|POST|PUT|DELETE /applications`
  - `GET|POST /applications/{application}/env-vars`, `PUT|DELETE /env-vars/{env_var}`
- **Versions & Validator** (`auth:sanctum`):
  - `GET|POST /applications/{application}/versions`
  - `GET /versions/{version}/validations`, `POST /versions/{version}/validate`
- **Deploy Generator & Lifecycle** (`auth:sanctum`):
  - `GET /applications/{application}/deploy-guide`
  - `GET /applications/{application}/deploy-script/download`
  - `GET /applications/{application}/deploy-guide/download`
  - `GET|POST /applications/{application}/deployments`
  - `POST /applications/{application}/deployments/stop`
  - `POST /applications/{application}/deployments/rollback`
