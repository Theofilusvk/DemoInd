export const SUBMISSION_STEPS = [
  { number: 1, title: 'Data aplikasi', subtitle: 'Nama & deskripsi' },
  { number: 2, title: 'Pilih stack', subtitle: 'Runtime proyek' },
  { number: 3, title: 'Susunan folder', subtitle: 'Panduan & aturan' },
  { number: 4, title: 'Upload & validasi', subtitle: 'Cek arsip .zip' },
  { number: 5, title: 'Environment & deploy', subtitle: 'Konfigurasi & rilis' },
];

export const DEPLOY_PIPELINE_STEPS = [
  {
    key: 'extract',
    label: 'Ekstrak arsip proyek',
    detail: 'Membuka arsip .zip ke direktori rilis terisolasi.',
  },
  {
    key: 'build',
    label: 'Build dependensi',
    detail: 'Menjalankan install dependensi dan optimasi autoload.',
  },
  {
    key: 'migrate',
    label: 'Migrate database',
    detail: 'Menjalankan migrasi database bila aplikasi menggunakan database.',
  },
  {
    key: 'run',
    label: 'Jalankan aplikasi',
    detail: 'Memuat konfigurasi runtime dan menyalakan service aplikasi.',
  },
  {
    key: 'url',
    label: 'Daftarkan URL subdomain',
    detail: 'Menghubungkan subdomain publik beserta sertifikat HTTPS.',
  },
  {
    key: 'health',
    label: 'Cek kesehatan HTTP',
    detail: 'Memastikan endpoint utama merespons 200 OK sebelum rilis diaktifkan.',
  },
];

export function isDatabaseStackByDefault(stackSlug) {
  return !/static|html|vite|react|vue|spa/i.test(String(stackSlug ?? ''));
}

export function getDefaultEnvKeysForStack(stackSlug) {
  const normalized = String(stackSlug ?? '').toLowerCase();

  if (/static|html/.test(normalized)) {
    return [];
  }

  if (/vite|react|vue|spa/.test(normalized)) {
    return [
      {
        key: 'VITE_API_URL',
        category: 'app',
        required: false,
        isSecret: false,
        defaultValue: '',
        placeholder: 'https://api.domain.com',
        hint: 'Opsional. Endpoint API backend jika aplikasi frontend memanggil API.',
      },
    ];
  }

  if (/node/.test(normalized)) {
    return [
      {
        key: 'PORT',
        category: 'app',
        required: true,
        isSecret: false,
        defaultValue: '3000',
        placeholder: '3000',
        hint: 'Port HTTP yang didengarkan oleh server Node.js.',
      },
      {
        key: 'NODE_ENV',
        category: 'app',
        required: true,
        isSecret: false,
        defaultValue: 'production',
        placeholder: 'production',
        hint: 'Mode runtime Node.js (gunakan production saat deploy).',
      },
      {
        key: 'DB_HOST',
        category: 'database',
        required: true,
        isSecret: false,
        defaultValue: '127.0.0.1',
        placeholder: '127.0.0.1',
        hint: 'Alamat server database aplikasi Node.js Anda.',
      },
      {
        key: 'DB_PORT',
        category: 'database',
        required: true,
        isSecret: false,
        defaultValue: '3306',
        placeholder: '3306',
        hint: 'Port koneksi database (3306 untuk MySQL, 5432 untuk PostgreSQL).',
      },
      {
        key: 'DB_DATABASE',
        category: 'database',
        required: true,
        isSecret: false,
        defaultValue: '',
        placeholder: 'Contoh: db_api_node',
        hint: 'Nama database yang digunakan layanan Node.js.',
      },
      {
        key: 'DB_USERNAME',
        category: 'database',
        required: true,
        isSecret: false,
        defaultValue: '',
        placeholder: 'Contoh: root atau app_user',
        hint: 'Nama pengguna database.',
      },
      {
        key: 'DB_PASSWORD',
        category: 'database',
        required: false,
        isSecret: true,
        defaultValue: '',
        placeholder: 'Kosongkan jika database tidak memakai password',
        hint: 'Opsional. Boleh dikosongkan untuk database lokal tanpa sandi.',
      },
    ];
  }

  return [
    {
      key: 'APP_NAME',
      category: 'app',
      required: true,
      isSecret: false,
      defaultValue: '',
      placeholder: 'Contoh: Kasir Warung',
      hint: 'Nama aplikasi yang tampil di judul halaman dan email sistem.',
    },
    {
      key: 'APP_KEY',
      category: 'app',
      required: true,
      isSecret: true,
      defaultValue: 'base64:dGVtcC1kZW1vaW5kLWtleS0zMi1ieXRlcy1yZWFkeQ==',
      placeholder: 'base64:...',
      hint: 'Kunci enkripsi sesi Laravel (hasil perintah php artisan key:generate).',
    },
    {
      key: 'DB_HOST',
      category: 'database',
      required: true,
      isSecret: false,
      defaultValue: '127.0.0.1',
      placeholder: '127.0.0.1 atau host database',
      hint: 'Alamat server database MySQL/PostgreSQL aplikasi Anda.',
    },
    {
      key: 'DB_PORT',
      category: 'database',
      required: true,
      isSecret: false,
      defaultValue: '3306',
      placeholder: '3306',
      hint: 'Port koneksi database (3306 untuk MySQL, 5432 untuk PostgreSQL).',
    },
    {
      key: 'DB_DATABASE',
      category: 'database',
      required: true,
      isSecret: false,
      defaultValue: '',
      placeholder: 'Contoh: db_kasir_warung',
      hint: 'Nama skema database yang digunakan saat php artisan migrate.',
    },
    {
      key: 'DB_USERNAME',
      category: 'database',
      required: true,
      isSecret: false,
      defaultValue: '',
      placeholder: 'Contoh: root atau app_user',
      hint: 'Nama pengguna database yang memiliki hak akses migrasi.',
    },
    {
      key: 'DB_PASSWORD',
      category: 'database',
      required: false,
      isSecret: true,
      defaultValue: '',
      placeholder: 'Kosongkan jika database tidak memakai password',
      hint: 'Opsional. Boleh dikosongkan untuk MySQL lokal tanpa sandi.',
    },
    {
      key: 'MAIL_FROM_ADDRESS',
      category: 'app',
      required: false,
      isSecret: false,
      defaultValue: '',
      placeholder: 'Contoh: no-reply@domain.com',
      hint: 'Opsional. Alamat pengirim jika aplikasi mengirim email notifikasi.',
    },
  ];
}

/**
 * Mengubah teks nama aplikasi menjadi slug subdomain yang aman.
 * @param {string} raw
 * @returns {string}
 */
export function slugifyAppName(raw) {
  return String(raw ?? '')
    .trim()
    .toLowerCase()
    .replace(/[^a-z0-9-]+/g, '-')
    .replace(/-{2,}/g, '-')
    .replace(/^-+|-+$/g, '');
}

/**
 * Validasi langkah 1: Data aplikasi.
 * @param {{ appName?: string, appDescription?: string }} input
 */
export function validateStepOne({ appName = '', appDescription = '' } = {}) {
  const errors = {
    appName: '',
    appDescription: '',
  };

  const trimmedName = String(appName).trim();
  const slug = slugifyAppName(trimmedName);

  if (!trimmedName) {
    errors.appName = 'Nama aplikasi wajib diisi.';
  } else if (slug.length < 3) {
    errors.appName = 'Nama aplikasi minimal 3 karakter huruf atau angka.';
  } else if (slug.length > 40) {
    errors.appName = 'Nama aplikasi maksimal 40 karakter.';
  }

  const trimmedDesc = String(appDescription).trim();
  if (!trimmedDesc) {
    errors.appDescription = 'Deskripsi singkat wajib diisi agar mudah dikenali di daftar deployment.';
  } else if (trimmedDesc.length < 10) {
    errors.appDescription = 'Deskripsi minimal 10 karakter.';
  }

  return {
    valid: !errors.appName && !errors.appDescription,
    slug,
    errors,
  };
}

/**
 * Mengelompokkan daftar aturan validasi berdasarkan rule_type untuk checklist langkah 3.
 * @param {Array<{ id: string, rule_type: string, value: string | number, severity: string, label: string }>} rules
 */
export function groupValidationRules(rules = []) {
  return {
    requiredFiles: rules.filter((r) => r.rule_type === 'required_file'),
    requiredDirs: rules.filter((r) => r.rule_type === 'required_dir'),
    forbiddenPaths: rules.filter((r) => r.rule_type === 'forbidden_path'),
    maxSizeRule: rules.find((r) => r.rule_type === 'max_size_mb') || null,
  };
}

/**
 * Memformat ringkasan hasil validasi sesuai format "X lulus, Y gagal, Z peringatan".
 * @param {{ passed?: number, failed?: number, warnings?: number } | null | undefined} summary
 */
export function formatValidationSummary(summary) {
  const passed = Number(summary?.passed ?? 0);
  const failed = Number(summary?.failed ?? 0);
  const warnings = Number(summary?.warnings ?? 0);
  return `${passed} lulus, ${failed} gagal, ${warnings} peringatan`;
}

/**
 * Validasi input environment pada langkah 5.
 * @param {Array<{ key: string, category?: string, required?: boolean }>} envKeys
 * @param {Record<string, string>} envValues
 * @param {{ useDatabase?: boolean, customEnvVars?: Array<{ id: string, key: string, value: string }> }} [options]
 */
export function validateEnvValues(
  envKeys = [],
  envValues = {},
  { useDatabase = true, customEnvVars = [] } = {},
) {
  /** @type {Record<string, string>} */
  const errors = {};
  /** @type {Record<string, string>} */
  const customErrors = {};

  const activePreset = envKeys.filter((item) => useDatabase || item.category !== 'database');
  const seenKeys = new Set();

  for (const item of activePreset) {
    seenKeys.add(String(item.key).toUpperCase());
    if (item.required && !String(envValues[item.key] ?? '').trim()) {
      errors[item.key] = `Nilai ${item.key} wajib diisi sebelum deploy.`;
    }
  }

  for (const row of customEnvVars) {
    const rawKey = String(row.key ?? '').trim();
    const rawVal = String(row.value ?? '').trim();
    if (!rawKey && !rawVal) continue;

    const normalizedKey = rawKey.toUpperCase();
    if (!normalizedKey) {
      customErrors[row.id] = 'Nama key wajib diisi jika value diisi.';
      continue;
    }
    if (!/^[A-Z][A-Z0-9_]*$/.test(normalizedKey)) {
      customErrors[row.id] = 'Key harus diawali huruf dan hanya berisi A-Z, 0-9, atau _.';
      continue;
    }
    if (seenKeys.has(normalizedKey)) {
      customErrors[row.id] = `Variabel ${normalizedKey} duplikat dengan daftar di atas.`;
      continue;
    }
    seenKeys.add(normalizedKey);
  }

  return {
    valid: Object.keys(errors).length === 0 && Object.keys(customErrors).length === 0,
    errors,
    customErrors,
  };
}
