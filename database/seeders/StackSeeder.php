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
                'slug' => 'static-html',
                'name' => 'Static HTML (Nginx)',
                'description' => 'Website statis HTML, CSS, dan JavaScript yang langsung disajikan oleh web server Nginx.',
                'is_active' => true,
                'guides' => [
                    ['step_order' => 1, 'path' => 'index.html', 'description' => 'Halaman utama website di folder root arsip.', 'is_required' => true],
                    ['step_order' => 2, 'path' => 'css/', 'description' => 'Berkas stylesheet CSS tampilan halaman.', 'is_required' => false],
                    ['step_order' => 3, 'path' => 'js/', 'description' => 'Skrip JavaScript client-side.', 'is_required' => false],
                    ['step_order' => 4, 'path' => 'assets/', 'description' => 'Gambar, ikon, dan font statis aplikasi.', 'is_required' => false],
                ],
                'rules' => [
                    ['rule_type' => 'required_file', 'value' => 'index.html', 'severity' => 'error', 'message' => 'File index.html wajib ada di root proyek statis.'],
                    ['rule_type' => 'forbidden_path', 'value' => '.env', 'severity' => 'error', 'message' => 'File .env tidak boleh ikut di arsip statis publik.'],
                    ['rule_type' => 'forbidden_path', 'value' => 'node_modules/', 'severity' => 'warning', 'message' => 'Folder node_modules/ tidak diperlukan untuk situs statis Nginx.'],
                    ['rule_type' => 'forbidden_path', 'value' => '.git/', 'severity' => 'warning', 'message' => 'Folder .git/ sebaiknya tidak disertakan dalam arsip.'],
                    ['rule_type' => 'max_size_mb', 'value' => '50', 'severity' => 'error', 'message' => 'Ukuran arsip zip melebihi batas maksimal 50 MB.'],
                ],
            ],
            [
                'slug' => 'nodejs',
                'name' => 'Node.js (Express / API)',
                'description' => 'Backend REST API atau web service berbasis Node.js dengan manajemen dependensi npm.',
                'is_active' => true,
                'guides' => [
                    ['step_order' => 1, 'path' => 'src/', 'description' => 'Direktori utama kode sumber aplikasi (route, controller, service).', 'is_required' => true],
                    ['step_order' => 2, 'path' => 'package.json', 'description' => 'Daftar paket npm dan skrip start di folder root.', 'is_required' => true],
                    ['step_order' => 3, 'path' => '.env.example', 'description' => 'Template variabel environment tanpa kredensial rahasia.', 'is_required' => true],
                    ['step_order' => 4, 'path' => 'package-lock.json', 'description' => 'Lockfile versi dependensi agar npm ci konsisten di server.', 'is_required' => false],
                ],
                'rules' => [
                    ['rule_type' => 'required_file', 'value' => 'package.json', 'severity' => 'error', 'message' => 'File package.json tidak ditemukan di root proyek Node.js.'],
                    ['rule_type' => 'required_file', 'value' => '.env.example', 'severity' => 'error', 'message' => 'File .env.example tidak ditemukan. Sertakan template env tanpa isi rahasia.'],
                    ['rule_type' => 'required_dir', 'value' => 'src', 'severity' => 'error', 'message' => 'Folder src/ tidak ditemukan di proyek Node.js.'],
                    ['rule_type' => 'forbidden_path', 'value' => '.env', 'severity' => 'error', 'message' => 'Jangan sertakan file .env berisi rahasia ke dalam arsip zip.'],
                    ['rule_type' => 'forbidden_path', 'value' => 'node_modules/', 'severity' => 'error', 'message' => 'Hapus folder node_modules/ sebelum zip; server menjalankan npm ci otomatis.'],
                    ['rule_type' => 'forbidden_path', 'value' => '.git/', 'severity' => 'warning', 'message' => 'Folder .git/ sebaiknya tidak disertakan saat upload.'],
                    ['rule_type' => 'max_size_mb', 'value' => '50', 'severity' => 'error', 'message' => 'Ukuran arsip zip melebihi batas maksimal 50 MB.'],
                ],
            ],
            [
                'slug' => 'vue',
                'name' => 'Vue (Vite SPA)',
                'description' => 'Single Page Application Vue 3 berbasis Vite yang dibuild dan disajikan oleh Nginx.',
                'is_active' => true,
                'guides' => [
                    ['step_order' => 1, 'path' => 'src/', 'description' => 'Kode komponen Vue, router, store, dan aset sumber.', 'is_required' => true],
                    ['step_order' => 2, 'path' => 'public/', 'description' => 'Aset statis publik yang disalin langsung ke root hasil build.', 'is_required' => false],
                    ['step_order' => 3, 'path' => 'index.html', 'description' => 'Entry HTML Vite di folder root proyek.', 'is_required' => true],
                    ['step_order' => 4, 'path' => 'package.json', 'description' => 'Daftar paket Vue/Vite dan skrip npm run build.', 'is_required' => true],
                    ['step_order' => 5, 'path' => 'vite.config.js', 'description' => 'Konfigurasi plugin Vue dan build Vite.', 'is_required' => false],
                ],
                'rules' => [
                    ['rule_type' => 'required_file', 'value' => 'package.json', 'severity' => 'error', 'message' => 'File package.json tidak ditemukan di root proyek Vue.'],
                    ['rule_type' => 'required_file', 'value' => 'index.html', 'severity' => 'error', 'message' => 'File index.html entry point Vite tidak ditemukan di root.'],
                    ['rule_type' => 'required_dir', 'value' => 'src', 'severity' => 'error', 'message' => 'Folder src/ tidak ditemukan di proyek Vue.'],
                    ['rule_type' => 'forbidden_path', 'value' => '.env', 'severity' => 'error', 'message' => 'Jangan sertakan file .env di zip; gunakan .env saat proses build di server.'],
                    ['rule_type' => 'forbidden_path', 'value' => 'node_modules/', 'severity' => 'error', 'message' => 'Hapus folder node_modules/ sebelum zip; dependensi dipasang otomatis lewat npm ci.'],
                    ['rule_type' => 'forbidden_path', 'value' => 'dist/', 'severity' => 'warning', 'message' => 'Folder dist/ hasil build lokal tidak perlu diikutkan jika build dilakukan di server.'],
                    ['rule_type' => 'forbidden_path', 'value' => '.git/', 'severity' => 'warning', 'message' => 'Folder .git/ sebaiknya tidak disertakan saat upload.'],
                    ['rule_type' => 'max_size_mb', 'value' => '50', 'severity' => 'error', 'message' => 'Ukuran arsip zip melebihi batas maksimal 50 MB.'],
                ],
            ],
            [
                'slug' => 'react',
                'name' => 'React (Vite SPA)',
                'description' => 'Single Page Application React berbasis Vite yang dibuild dan disajikan oleh Nginx.',
                'is_active' => true,
                'guides' => [
                    ['step_order' => 1, 'path' => 'src/', 'description' => 'Kode komponen React (JSX/TSX), hooks, dan halaman aplikasi.', 'is_required' => true],
                    ['step_order' => 2, 'path' => 'public/', 'description' => 'Aset statis publik yang disalin ke folder hasil build.', 'is_required' => false],
                    ['step_order' => 3, 'path' => 'index.html', 'description' => 'Entry HTML Vite di folder root proyek.', 'is_required' => true],
                    ['step_order' => 4, 'path' => 'package.json', 'description' => 'Daftar paket React/Vite dan skrip npm run build.', 'is_required' => true],
                    ['step_order' => 5, 'path' => 'vite.config.js', 'description' => 'Konfigurasi plugin React dan build Vite.', 'is_required' => false],
                ],
                'rules' => [
                    ['rule_type' => 'required_file', 'value' => 'package.json', 'severity' => 'error', 'message' => 'File package.json tidak ditemukan di root proyek React.'],
                    ['rule_type' => 'required_file', 'value' => 'index.html', 'severity' => 'error', 'message' => 'File index.html entry point Vite tidak ditemukan di root.'],
                    ['rule_type' => 'required_dir', 'value' => 'src', 'severity' => 'error', 'message' => 'Folder src/ tidak ditemukan di proyek React.'],
                    ['rule_type' => 'forbidden_path', 'value' => '.env', 'severity' => 'error', 'message' => 'Jangan sertakan file .env di zip; gunakan variabel environment saat build di server.'],
                    ['rule_type' => 'forbidden_path', 'value' => 'node_modules/', 'severity' => 'error', 'message' => 'Hapus folder node_modules/ sebelum zip; dependensi dipasang otomatis lewat npm ci.'],
                    ['rule_type' => 'forbidden_path', 'value' => 'dist/', 'severity' => 'warning', 'message' => 'Folder dist/ hasil build lokal tidak perlu diikutkan jika build dilakukan di server.'],
                    ['rule_type' => 'forbidden_path', 'value' => '.git/', 'severity' => 'warning', 'message' => 'Folder .git/ sebaiknya tidak disertakan saat upload.'],
                    ['rule_type' => 'max_size_mb', 'value' => '50', 'severity' => 'error', 'message' => 'Ukuran arsip zip melebihi batas maksimal 50 MB.'],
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

            foreach ($entry['guides'] as $guide) {
                StackFolderGuide::updateOrCreate(
                    [
                        'stack_id' => $stack->id,
                        'path' => $guide['path'],
                    ],
                    [
                        'step_order' => $guide['step_order'],
                        'description' => $guide['description'],
                        'is_required' => $guide['is_required'],
                    ],
                );
            }

            foreach ($entry['rules'] as $rule) {
                StackRule::updateOrCreate(
                    [
                        'stack_id' => $stack->id,
                        'rule_type' => $rule['rule_type'],
                        'value' => $rule['value'],
                    ],
                    [
                        'severity' => $rule['severity'],
                        'message' => $rule['message'],
                    ],
                );
            }
        }
    }
}
