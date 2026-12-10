<?php

namespace Database\Seeders;

use App\Models\Stack;
use App\Models\StackFolderGuide;
use App\Models\StackRule;
use Illuminate\Database\Seeder;

class StackSeeder extends Seeder
{
    public function run(): void
    {
        $catalog = [
            [
                'slug' => 'laravel',
                'name' => 'Laravel',
                'description' => 'Framework PHP web & API modern dengan Composer, Artisan, serta pilihan view Blade, Vue, atau React.',
                'is_active' => true,
                'guides' => [
                    ['step_order' => 1, 'path' => 'app/', 'description' => 'Kode utama aplikasi: controller, model, service.', 'is_required' => true, 'view_scope' => null],
                    ['step_order' => 2, 'path' => 'bootstrap/', 'description' => 'File untuk menjalankan framework.', 'is_required' => true, 'view_scope' => null],
                    ['step_order' => 3, 'path' => 'config/', 'description' => 'File konfigurasi aplikasi.', 'is_required' => true, 'view_scope' => null],
                    ['step_order' => 4, 'path' => 'database/', 'description' => 'Migration dan seeder untuk membuat tabel.', 'is_required' => true, 'view_scope' => null],
                    ['step_order' => 5, 'path' => 'public/', 'description' => 'Pintu masuk web. Harus berisi index.php.', 'is_required' => true, 'view_scope' => null],
                    ['step_order' => 6, 'path' => 'resources/', 'description' => 'View (Blade/Vue/React) dan aset mentah (css, js).', 'is_required' => true, 'view_scope' => null],
                    ['step_order' => 7, 'path' => 'resources/views/', 'description' => 'Template view Blade (*.blade.php).', 'is_required' => false, 'view_scope' => 'blade'],
                    ['step_order' => 8, 'path' => 'resources/js/', 'description' => 'Kode komponen Vue/React dan entry Vite.', 'is_required' => true, 'view_scope' => 'js'],
                    ['step_order' => 9, 'path' => 'routes/', 'description' => 'Daftar URL aplikasi (web.php, api.php).', 'is_required' => true, 'view_scope' => null],
                    ['step_order' => 10, 'path' => 'storage/', 'description' => 'Tempat log, cache, dan file upload.', 'is_required' => true, 'view_scope' => null],
                    ['step_order' => 11, 'path' => 'artisan', 'description' => 'Letakkan di root untuk menjalankan perintah Artisan CLI.', 'is_required' => true, 'view_scope' => null],
                    ['step_order' => 12, 'path' => 'composer.json', 'description' => 'Daftar dependensi PHP di root proyek.', 'is_required' => true, 'view_scope' => null],
                    ['step_order' => 13, 'path' => 'composer.lock', 'description' => 'Lockfile versi paket Composer (disarankan disertakan agar build konsisten).', 'is_required' => false, 'view_scope' => null],
                    ['step_order' => 14, 'path' => 'package.json', 'description' => 'Daftar dependensi Vue/React & skrip npm run build.', 'is_required' => true, 'view_scope' => 'js'],
                    ['step_order' => 15, 'path' => 'package-lock.json', 'description' => 'Lockfile npm agar build Vue/React konsisten.', 'is_required' => false, 'view_scope' => 'js'],
                    ['step_order' => 16, 'path' => 'vite.config.js', 'description' => 'Konfigurasi build Vite untuk Laravel + Vue/React.', 'is_required' => false, 'view_scope' => 'js'],
                    ['step_order' => 17, 'path' => '.env', 'description' => 'Sertakan .env (dibaca otomatis untuk langkah DB & env) atau .env.example.', 'is_required' => true, 'view_scope' => null],
                ],
                'rules' => [
                    ['rule_type' => 'required_file', 'value' => 'artisan', 'severity' => 'error', 'message' => 'File artisan tidak ditemukan di root proyek Laravel.', 'view_scope' => null],
                    ['rule_type' => 'required_file', 'value' => 'composer.json', 'severity' => 'error', 'message' => 'File composer.json tidak ditemukan di root proyek Laravel.', 'view_scope' => null],
                    ['rule_type' => 'required_file', 'value' => '.env|.env.example', 'severity' => 'error', 'message' => 'Sertakan file .env (atau .env.example) di root proyek.', 'view_scope' => null],
                    ['rule_type' => 'required_file', 'value' => 'public/index.php', 'severity' => 'error', 'message' => 'File public/index.php tidak ditemukan.', 'view_scope' => null],
                    ['rule_type' => 'required_dir', 'value' => 'app', 'severity' => 'error', 'message' => 'Folder app/ tidak ditemukan.', 'view_scope' => null],
                    ['rule_type' => 'required_dir', 'value' => 'bootstrap', 'severity' => 'error', 'message' => 'Folder bootstrap/ tidak ditemukan.', 'view_scope' => null],
                    ['rule_type' => 'required_dir', 'value' => 'config', 'severity' => 'error', 'message' => 'Folder config/ tidak ditemukan.', 'view_scope' => null],
                    ['rule_type' => 'required_dir', 'value' => 'database', 'severity' => 'error', 'message' => 'Folder database/ tidak ditemukan.', 'view_scope' => null],
                    ['rule_type' => 'required_dir', 'value' => 'public', 'severity' => 'error', 'message' => 'Folder public/ tidak ditemukan.', 'view_scope' => null],
                    ['rule_type' => 'required_dir', 'value' => 'routes', 'severity' => 'error', 'message' => 'Folder routes/ tidak ditemukan.', 'view_scope' => null],
                    ['rule_type' => 'required_dir', 'value' => 'storage', 'severity' => 'error', 'message' => 'Folder storage/ tidak ditemukan.', 'view_scope' => null],
                    ['rule_type' => 'required_file', 'value' => 'package.json', 'severity' => 'error', 'message' => 'View Vue/React pada Laravel membutuhkan file package.json di root proyek.', 'view_scope' => 'js'],
                    ['rule_type' => 'required_dir', 'value' => 'resources/js', 'severity' => 'error', 'message' => 'View Vue/React pada Laravel membutuhkan folder resources/js/.', 'view_scope' => 'js'],
                    ['rule_type' => 'forbidden_path', 'value' => 'vendor/', 'severity' => 'warning', 'message' => 'Folder vendor/ tidak wajib diupload; sertakan composer.lock agar install di container lebih cepat.', 'view_scope' => null],
                    ['rule_type' => 'forbidden_path', 'value' => 'node_modules/', 'severity' => 'warning', 'message' => 'Folder node_modules/ sebaiknya dikecualikan agar ukuran ZIP ringkas; dependensi dipasang via npm ci.', 'view_scope' => 'js'],
                    ['rule_type' => 'forbidden_path', 'value' => 'public/build/', 'severity' => 'warning', 'message' => 'Folder public/build/ hasil build lokal tidak wajib diikutkan jika build dijalankan di server.', 'view_scope' => 'js'],
                    ['rule_type' => 'forbidden_path', 'value' => '.git/', 'severity' => 'warning', 'message' => 'Folder .git/ tidak diperlukan saat deploy.', 'view_scope' => null],
                    ['rule_type' => 'max_image_size_kb', 'value' => '2048', 'severity' => 'warning', 'message' => 'Ada aset gambar melebihi 2048 KB (2 MB) meski sudah melalui optimasi otomatis.', 'view_scope' => null],
                    ['rule_type' => 'max_size_mb', 'value' => '50', 'severity' => 'error', 'message' => 'Ukuran arsip zip melebihi batas maksimal 50 MB.', 'view_scope' => null],
                ],
            ],
            [
                'slug' => 'static-html',
                'name' => 'Static HTML (Nginx)',
                'description' => 'Website statis HTML, CSS, dan JavaScript yang langsung disajikan oleh web server Nginx.',
                'is_active' => true,
                'guides' => [
                    ['step_order' => 1, 'path' => '*.html', 'description' => 'Minimal 1 file HTML utama di root (misal index.html, home.html, atau landing.html).', 'is_required' => true, 'view_scope' => null],
                    ['step_order' => 2, 'path' => 'css/', 'description' => 'Berkas stylesheet CSS tampilan halaman.', 'is_required' => false, 'view_scope' => null],
                    ['step_order' => 3, 'path' => 'js/', 'description' => 'Skrip JavaScript client-side.', 'is_required' => false, 'view_scope' => null],
                    ['step_order' => 4, 'path' => 'assets/', 'description' => 'Gambar, ikon, dan font statis aplikasi.', 'is_required' => false, 'view_scope' => null],
                ],
                'rules' => [
                    ['rule_type' => 'required_file', 'value' => '*.html', 'severity' => 'error', 'message' => 'Minimal 1 file HTML (*.html, misal index.html atau home.html) wajib tersedia di root proyek.', 'view_scope' => null],
                    ['rule_type' => 'max_image_size_kb', 'value' => '2048', 'severity' => 'warning', 'message' => 'Ada aset gambar melebihi 2048 KB (2 MB) meski sudah melalui optimasi otomatis.', 'view_scope' => null],
                    ['rule_type' => 'max_size_mb', 'value' => '50', 'severity' => 'error', 'message' => 'Ukuran arsip zip melebihi batas maksimal 50 MB.', 'view_scope' => null],
                ],
            ],
            [
                'slug' => 'nodejs',
                'name' => 'Node.js (Express / API)',
                'description' => 'Backend REST API atau web service berbasis Node.js dengan manajemen dependensi npm.',
                'is_active' => true,
                'guides' => [
                    ['step_order' => 1, 'path' => 'src/', 'description' => 'Folder sumber kode (src/ atau app/) atau file entry root seperti index.js / server.js.', 'is_required' => true, 'view_scope' => null],
                    ['step_order' => 2, 'path' => 'package.json', 'description' => 'Daftar paket npm dan skrip start di folder root.', 'is_required' => true, 'view_scope' => null],
                    ['step_order' => 3, 'path' => 'package-lock.json', 'description' => 'Lockfile versi dependensi agar npm ci konsisten & lebih cepat (disarankan).', 'is_required' => false, 'view_scope' => null],
                    ['step_order' => 4, 'path' => '.env', 'description' => 'Sertakan .env (dibaca otomatis oleh DemoInd) atau .env.example.', 'is_required' => true, 'view_scope' => null],
                ],
                'rules' => [
                    ['rule_type' => 'required_file', 'value' => 'package.json', 'severity' => 'error', 'message' => 'File package.json tidak ditemukan di root proyek Node.js.', 'view_scope' => null],
                    ['rule_type' => 'required_file', 'value' => '.env|.env.example', 'severity' => 'error', 'message' => 'Sertakan file .env (atau .env.example) di root proyek Node.js.', 'view_scope' => null],
                    ['rule_type' => 'required_dir', 'value' => 'src|app|index.js|server.js|app.js', 'severity' => 'error', 'message' => 'Direktori kode (src/, app/) atau file entry (index.js, server.js, app.js) tidak ditemukan.', 'view_scope' => null],
                    ['rule_type' => 'forbidden_path', 'value' => 'node_modules/', 'severity' => 'error', 'message' => 'Hapus folder node_modules/ sebelum zip dan sertakan package-lock.json.', 'view_scope' => null],
                    ['rule_type' => 'forbidden_path', 'value' => '.git/', 'severity' => 'warning', 'message' => 'Folder .git/ sebaiknya tidak disertakan saat upload.', 'view_scope' => null],
                    ['rule_type' => 'max_size_mb', 'value' => '50', 'severity' => 'error', 'message' => 'Ukuran arsip zip melebihi batas maksimal 50 MB.', 'view_scope' => null],
                ],
            ],
            [
                'slug' => 'php-native',
                'name' => 'PHP Native (Basic PHP)',
                'description' => 'Website PHP murni tanpa framework (prosedural atau OOP dasar) dengan Nginx + PHP-FPM dan opsi database MySQL/PostgreSQL.',
                'is_active' => true,
                'guides' => [
                    ['step_order' => 1, 'path' => '*.php', 'description' => 'Minimal 1 file PHP di root proyek (misal index.php, home.php, atau proses.php).', 'is_required' => true, 'view_scope' => null],
                    ['step_order' => 2, 'path' => 'config/', 'description' => 'File koneksi database (misal config/koneksi.php).', 'is_required' => false, 'view_scope' => null],
                    ['step_order' => 3, 'path' => 'assets/', 'description' => 'Aset CSS, JS, dan gambar website.', 'is_required' => false, 'view_scope' => null],
                    ['step_order' => 4, 'path' => '.env', 'description' => 'Opsional. Sertakan .env jika memakai konfigurasi DB otomatis.', 'is_required' => false, 'view_scope' => null],
                ],
                'rules' => [
                    ['rule_type' => 'required_file', 'value' => '*.php', 'severity' => 'error', 'message' => 'Minimal 1 file PHP (*.php, misal index.php atau home.php) wajib tersedia di root proyek.', 'view_scope' => null],
                    ['rule_type' => 'max_image_size_kb', 'value' => '2048', 'severity' => 'warning', 'message' => 'Ada aset gambar melebihi 2048 KB (2 MB) meski sudah melalui optimasi otomatis.', 'view_scope' => null],
                    ['rule_type' => 'max_size_mb', 'value' => '50', 'severity' => 'error', 'message' => 'Ukuran arsip zip melebihi batas maksimal 50 MB.', 'view_scope' => null],
                ],
            ],
        ];

        foreach ($catalog as $entry) {
            $stack = Stack::updateOrCreate(
                ['slug' => $entry['slug']],
                [
                    'name' => $entry['name'],
                    'description' => $entry['description'],
                    'is_active' => $entry['is_active'],
                ],
            );

            $guidePaths = [];
            foreach ($entry['guides'] as $guide) {
                $guidePaths[] = $guide['path'];
                StackFolderGuide::updateOrCreate(
                    [
                        'stack_id' => $stack->id,
                        'path' => $guide['path'],
                    ],
                    [
                        'step_order' => $guide['step_order'],
                        'description' => $guide['description'],
                        'is_required' => $guide['is_required'],
                        'view_scope' => $guide['view_scope'] ?? null,
                    ],
                );
            }
            $stack->folderGuides()->whereNotIn('path', $guidePaths)->delete();

            $activeRuleIds = [];
            foreach ($entry['rules'] as $rule) {
                $record = StackRule::updateOrCreate(
                    [
                        'stack_id' => $stack->id,
                        'rule_type' => $rule['rule_type'],
                        'value' => $rule['value'],
                    ],
                    [
                        'severity' => $rule['severity'],
                        'message' => $rule['message'],
                        'view_scope' => $rule['view_scope'] ?? null,
                    ],
                );
                $activeRuleIds[] = $record->id;
            }
            $stack->rules()->whereNotIn('id', $activeRuleIds)->delete();
        }

        // Hapus stack React/Vue standalone lama jika belum dipakai aplikasi, atau nonaktifkan jika masih terhubung.
        Stack::whereIn('slug', ['vue', 'react'])->get()->each(function (Stack $old) {
            if ($old->applications()->doesntExist()) {
                $old->delete();
            } else {
                $old->update(['is_active' => false]);
            }
        });
    }
}
