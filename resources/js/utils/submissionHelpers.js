export const SUBMISSION_STEPS = [
  { number: 1, title: 'Data aplikasi', subtitle: 'Nama & deskripsi' },
  { number: 2, title: 'Pilih stack', subtitle: 'Runtime proyek' },
  { number: 3, title: 'Aturan arsip', subtitle: 'Struktur & syarat' },
  { number: 4, title: 'Upload & validasi', subtitle: 'Cek arsip .zip' },
  { number: 5, title: 'Database & deploy', subtitle: 'Env & rilis' },
];

export const APPROVED_DB_ENGINES = [
  { value: 'mysql', label: 'MySQL', defaultPort: '3306' },
  { value: 'pgsql', label: 'PostgreSQL', defaultPort: '5432' },
];

export const LARAVEL_VIEW_OPTIONS = [
  {
    value: 'blade',
    label: 'Blade',
    description: 'Template view server-side bawaan Laravel (resources/views/).',
  },
  {
    value: 'vue',
    label: 'Vue',
    description: 'Frontend Vue 3 terintegrasi Laravel via Vite / Inertia.',
  },
  {
    value: 'react',
    label: 'React',
    description: 'Frontend React terintegrasi Laravel via Vite / Inertia.',
  },
];

export function filterByLaravelViews(items = [], stackSlug = '', laravelViews = ['blade']) {
  const list = Array.isArray(items) ? items : [];
  if (String(stackSlug ?? '').toLowerCase() !== 'laravel') {
    return list.filter((item) => !item?.view_scope);
  }

  const selected = new Set(
    (Array.isArray(laravelViews) && laravelViews.length > 0 ? laravelViews : ['blade'])
      .map((v) => String(v).toLowerCase()),
  );
  const usesJs = selected.has('vue') || selected.has('react');

  return list.filter((item) => {
    const scope = item?.view_scope ? String(item.view_scope).toLowerCase() : '';
    if (!scope) return true;
    if (scope === 'js') return usesJs;
    return selected.has(scope);
  });
}

export function formatLaravelViews(views = []) {
  const list = Array.isArray(views) && views.length > 0 ? views : ['blade'];
  const labels = { blade: 'Blade', vue: 'Vue', react: 'React' };
  return list.map((v) => labels[String(v).toLowerCase()] || v).join(', ');
}

export function buildIsolatedDbPreview(user, appName = '', appId = null) {
  const userId = user?.id ?? 'X';
  const rawUser = String(user?.name || user?.email?.split('@')[0] || 'user')
    .toLowerCase()
    .replace(/[^a-z0-9]+/g, '_')
    .replace(/^_+|_+$/g, '')
    .slice(0, 16) || 'user';
  const dbUsername = `u${userId}_${rawUser}`;

  const rawDbSource = slugifyAppName(appName) || 'aplikasi';
  let sanitizedDb = rawDbSource
    .toLowerCase()
    .replace(/[^a-z0-9]+/g, '_')
    .replace(/^_+|_+$/g, '');
  const userPrefix = `u${userId}_`;
  if (sanitizedDb.startsWith(userPrefix)) {
    sanitizedDb = sanitizedDb.slice(userPrefix.length).replace(/^_+|_+$/g, '');
  }
  const idSegment = appId ? `a${appId}` : 'a{id}';
  const dbName = `u${userId}_${idSegment}_${(sanitizedDb || 'aplikasi').slice(0, 36)}`;

  return { dbUsername, dbName };
}

export const DEPLOY_PIPELINE_STEPS = [
  {
    key: 'app',
    label: 'Simpan informasi aplikasi',
    detail: 'Memastikan data aplikasi, stack, dan pilihan view tersimpan di server.',
  },
  {
    key: 'database',
    label: 'Siapkan database terisolasi',
    detail: 'Backend membuat user & database MySQL/PostgreSQL terisolasi secara otomatis bila diaktifkan.',
  },
  {
    key: 'env',
    label: 'Enkripsi environment variables',
    detail: 'Menyimpan konfigurasi .env dengan enkripsi aman untuk nilai rahasia.',
  },
  {
    key: 'docker',
    label: 'Build & jalankan container Docker di server',
    detail: 'Docker Engine Server menyusun Dockerfile, membangun image, dan menyalakan container.',
  },
  {
    key: 'activate',
    label: 'Verifikasi container & URL aktif',
    detail: 'Mendaftarkan rilis aktif dan mencatat log output container.',
  },
  {
    key: 'done',
    label: 'Selesai & buka halaman detail',
    detail: 'Menyegarkan daftar aplikasi dan mengarahkan Anda ke halaman Detail.',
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
        hint: 'Alamat host database MySQL atau PostgreSQL yang disetujui.',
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
        hint: 'Nama database aplikasi Anda.',
      },
      {
        key: 'DB_USERNAME',
        category: 'database',
        required: true,
        isSecret: false,
        defaultValue: '',
        placeholder: 'Contoh: app_user',
        hint: 'Nama pengguna database.',
      },
      {
        key: 'DB_PASSWORD',
        category: 'database',
        required: true,
        isSecret: true,
        defaultValue: '',
        placeholder: 'Masukkan kata sandi database (wajib)',
        hint: 'Wajib diisi untuk keamanan koneksi database production.',
      },
    ];
  }

  if (/php-native/.test(normalized)) {
    return [
      {
        key: 'APP_NAME',
        category: 'app',
        required: true,
        isSecret: false,
        defaultValue: '',
        placeholder: 'Contoh: Web Profil PHP',
        hint: 'Nama aplikasi PHP Native Anda.',
      },
      {
        key: 'DB_HOST',
        category: 'database',
        required: true,
        isSecret: false,
        defaultValue: '127.0.0.1',
        placeholder: '127.0.0.1',
        hint: 'Alamat server database MySQL atau PostgreSQL.',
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
        placeholder: 'Contoh: db_web_php',
        hint: 'Nama database MySQL atau PostgreSQL.',
      },
      {
        key: 'DB_USERNAME',
        category: 'database',
        required: true,
        isSecret: false,
        defaultValue: '',
        placeholder: 'Contoh: u_app_1',
        hint: 'Username koneksi database.',
      },
      {
        key: 'DB_PASSWORD',
        category: 'database',
        required: true,
        isSecret: true,
        defaultValue: '',
        placeholder: 'Masukkan kata sandi database (wajib)',
        hint: 'Wajib diisi untuk keamanan koneksi database production.',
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
      hint: 'Alamat server database MySQL atau PostgreSQL.',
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
      placeholder: 'Contoh: app_user',
      hint: 'Nama pengguna database yang memiliki hak akses migrasi.',
    },
    {
      key: 'DB_PASSWORD',
      category: 'database',
      required: true,
      isSecret: true,
      defaultValue: '',
      placeholder: 'Masukkan kata sandi database (wajib)',
      hint: 'Wajib diisi untuk keamanan koneksi database production.',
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

export function formatRuleGuideText(rule) {
  const value = String(rule?.value ?? '');
  if (rule?.rule_type === 'required_file') {
    if (value.includes('*.html')) {
      return 'Minimal 1 file HTML di root proyek (nama bebas, misal index.html atau home.html).';
    }
    if (value.includes('*.php')) {
      return 'Minimal 1 file PHP di root proyek (nama bebas, misal index.php atau home.php).';
    }
    if (value === '.env|.env.example') {
      return 'Sertakan .env (langsung terbaca otomatis di Langkah 5) atau .env.example.';
    }
    if (value.includes('|')) {
      return 'Minimal salah satu file berikut tersedia di arsip.';
    }
    return 'File wajib tersedia sebelum proyek dikompres ke .zip.';
  }

  if (rule?.rule_type === 'required_dir') {
    if (value.includes('|')) {
      return 'Minimal salah satu folder atau file entry berikut tersedia.';
    }
    return 'Direktori wajib tersedia di struktur arsip proyek.';
  }

  if (rule?.rule_type === 'forbidden_path') {
    return rule.severity === 'error'
      ? 'Tidak diperbolehkan ikut dikompres ke dalam arsip .zip.'
      : 'Sebaiknya dikecualikan agar ukuran arsip ringan dan upload cepat.';
  }

  if (rule?.rule_type === 'max_size_mb') {
    return `Ukuran maksimal arsip .zip adalah ${value} MB.`;
  }

  if (rule?.rule_type === 'max_image_size_kb') {
    return `Batas maksimal ukuran per aset gambar adalah ${value} KB (gambar besar otomatis di-resize saat upload).`;
  }

  return rule?.label || '';
}

export function slugifyAppName(raw) {
  return String(raw ?? '')
    .trim()
    .toLowerCase()
    .replace(/[^a-z0-9-]+/g, '-')
    .replace(/-{2,}/g, '-')
    .replace(/^-+|-+$/g, '');
}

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

export function groupValidationRules(rules = []) {
  return {
    requiredFiles: rules.filter((r) => r.rule_type === 'required_file'),
    requiredDirs: rules.filter((r) => r.rule_type === 'required_dir'),
    forbiddenPaths: rules.filter((r) => r.rule_type === 'forbidden_path'),
    maxSizeRule: rules.find((r) => r.rule_type === 'max_size_mb') || null,
    maxImageRule: rules.find((r) => r.rule_type === 'max_image_size_kb') || null,
  };
}

export function formatValidationSummary(summary) {
  const passed = Number(summary?.passed ?? 0);
  const failed = Number(summary?.failed ?? 0);
  const warnings = Number(summary?.warnings ?? 0);
  return `${passed} lulus, ${failed} gagal, ${warnings} peringatan`;
}

export function validateEnvValues(
  envKeys = [],
  envValues = {},
  { useDatabase = true, customEnvVars = [] } = {},
) {
  const errors = {};
  const customErrors = {};

  // Variabel database (DB_*) otomatis dibuat dan disuntikkan oleh backend saat deploy
  const activePreset = envKeys.filter((item) => item.category !== 'database');
  const seenKeys = new Set(
    useDatabase
      ? ['DB_CONNECTION', 'DB_HOST', 'DB_PORT', 'DB_DATABASE', 'DB_USERNAME', 'DB_PASSWORD']
      : [],
  );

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
