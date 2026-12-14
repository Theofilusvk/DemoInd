<script setup>
import { computed, onMounted, reactive, ref, watch } from 'vue';
import { BarChart3, Pencil, Plus, Search, Trash2, Users } from 'lucide-vue-next';
import DashboardLayout from '@/layouts/DashboardLayout.vue';
import ActionConfirmDialog from '@/components/deployments/ActionConfirmDialog.vue';
import { UiBadge, UiButton, UiCard, UiDrawer, UiInput } from '@/components/ui';
import { adminApi } from '@/services/adminApi';
import { extractApiError } from '@/services/applicationApi';
import { useAuthStore } from '@/stores/auth';
import { useToastStore } from '@/stores/toast';
import { formatWibTimestamp } from '@/utils/deploymentHelpers';

const authStore = useAuthStore();
const toastStore = useToastStore();

const users = ref([]);
const loading = ref(false);
const search = ref('');
const roleFilter = ref('');
const verifiedFilter = ref('');

const drawerOpen = ref(false);
const saving = ref(false);
const editingUser = ref(null);
const formError = ref('');

const confirmDeleteOpen = ref(false);
const deletingUser = ref(null);
const deleting = ref(false);

const form = reactive({
  name: '',
  email: '',
  password: '',
  role: 'user',
  is_verified: true,
});

const drawerTitle = computed(() =>
  editingUser.value ? `Edit Akun: ${editingUser.value.name}` : 'Tambah Akun Baru',
);

async function fetchUsers() {
  loading.value = true;
  try {
    const params = {};
    if (search.value.trim()) params.search = search.value.trim();
    if (roleFilter.value) params.role = roleFilter.value;
    if (verifiedFilter.value !== '') params.verified = verifiedFilter.value;
    users.value = await adminApi.listUsers(params);
  } catch (err) {
    toastStore.push({
      title: 'Gagal memuat daftar akun',
      description: extractApiError(err, 'Coba muat ulang halaman.'),
      variant: 'error',
    });
  } finally {
    loading.value = false;
  }
}

let searchTimer = null;
watch([search, roleFilter, verifiedFilter], () => {
  clearTimeout(searchTimer);
  searchTimer = setTimeout(fetchUsers, 250);
});

onMounted(fetchUsers);

function openCreate() {
  editingUser.value = null;
  form.name = '';
  form.email = '';
  form.password = '';
  form.role = 'user';
  form.is_verified = true;
  formError.value = '';
  drawerOpen.value = true;
}

function openEdit(user) {
  editingUser.value = user;
  form.name = user.name;
  form.email = user.email;
  form.password = '';
  form.role = user.role;
  form.is_verified = Boolean(user.is_verified);
  formError.value = '';
  drawerOpen.value = true;
}

async function handleSubmit() {
  formError.value = '';
  if (!form.name.trim() || !form.email.trim()) {
    formError.value = 'Nama dan email wajib diisi.';
    return;
  }
  if (!editingUser.value && form.password.length < 6) {
    formError.value = 'Kata sandi minimal 6 karakter untuk akun baru.';
    return;
  }

  saving.value = true;
  try {
    const payload = {
      name: form.name.trim(),
      email: form.email.trim(),
      role: form.role,
      is_verified: Boolean(form.is_verified),
    };
    if (form.password.trim()) {
      payload.password = form.password;
    }

    if (editingUser.value) {
      await adminApi.updateUser(editingUser.value.id, payload);
      toastStore.push({ title: 'Akun diperbarui', variant: 'success' });
    } else {
      await adminApi.createUser(payload);
      toastStore.push({ title: 'Akun baru ditambahkan', variant: 'success' });
    }
    drawerOpen.value = false;
    await fetchUsers();
  } catch (err) {
    formError.value = extractApiError(err, 'Gagal menyimpan data akun.');
  } finally {
    saving.value = false;
  }
}

function requestDelete(user) {
  deletingUser.value = user;
  confirmDeleteOpen.value = true;
}

async function confirmDelete() {
  if (!deletingUser.value || deleting.value) return;
  deleting.value = true;
  try {
    await adminApi.deleteUser(deletingUser.value.id);
    toastStore.push({ title: `Akun ${deletingUser.value.email} dihapus`, variant: 'info' });
    confirmDeleteOpen.value = false;
    deletingUser.value = null;
    await fetchUsers();
  } catch (err) {
    toastStore.push({
      title: 'Gagal menghapus akun',
      description: extractApiError(err, 'Coba ulangi beberapa saat lagi.'),
      variant: 'error',
    });
  } finally {
    deleting.value = false;
  }
}

function formatDate(raw) {
  return raw ? formatWibTimestamp(new Date(raw)) : '—';
}
</script>

<template>
  <DashboardLayout :show-tabs="false">
    <section aria-label="Kelola Akun Pengguna" class="space-y-6">
      <div class="flex flex-col sm:flex-row sm:items-end justify-between gap-4">
        <div class="space-y-1">
          <h1 class="text-xl sm:text-2xl font-semibold tracking-tight text-(--ink-900)">
            Kelola Akun Pengguna
          </h1>
          <p class="text-sm text-(--ink-500)">
            Tambah, ubah hak akses role, status verifikasi email, atau hapus akun pengguna DemoInd.
          </p>
        </div>

        <div class="flex flex-wrap items-center gap-2 shrink-0">
          <div class="inline-flex rounded-md border border-(--border) bg-(--card) p-1 gap-1">
            <RouterLink
              to="/admin"
              class="h-7 px-3 inline-flex items-center gap-1.5 rounded-sm text-xs font-medium text-(--ink-700) hover:text-(--ink-900)"
            >
              <BarChart3 class="h-3.5 w-3.5" aria-hidden="true" />
              <span>Dashboard Analitik</span>
            </RouterLink>
            <RouterLink
              to="/admin/users"
              class="h-7 px-3 inline-flex items-center gap-1.5 rounded-sm text-xs font-medium bg-(--ink-900) text-white"
            >
              <Users class="h-3.5 w-3.5" aria-hidden="true" />
              <span>Kelola Akun</span>
            </RouterLink>
          </div>

          <UiButton variant="primary" size="sm" @click="openCreate">
            <Plus class="h-4 w-4" aria-hidden="true" />
            <span>Tambah Akun</span>
          </UiButton>
        </div>
      </div>

      <!-- Filter & Search -->
      <UiCard padding="md" class="flex flex-col sm:flex-row gap-3 items-stretch sm:items-center justify-between">
        <div class="relative flex-1 max-w-sm">
          <Search class="h-4 w-4 text-(--ink-500) absolute left-3 top-1/2 -translate-y-1/2" aria-hidden="true" />
          <input
            v-model="search"
            type="search"
            placeholder="Cari nama atau email akun..."
            class="h-9 w-full rounded-md border border-(--border) bg-(--bg) pl-9 pr-3 text-xs text-(--ink-900) placeholder:text-(--ink-500) focus:outline-none focus:border-(--ink-900)"
          />
        </div>

        <div class="flex flex-wrap items-center gap-2">
          <select
            v-model="roleFilter"
            aria-label="Filter role"
            class="h-9 rounded-md border border-(--border) bg-(--card) px-2.5 text-xs text-(--ink-900)"
          >
            <option value="">Semua role</option>
            <option value="user">User</option>
            <option value="admin">Admin</option>
          </select>

          <select
            v-model="verifiedFilter"
            aria-label="Filter verifikasi"
            class="h-9 rounded-md border border-(--border) bg-(--card) px-2.5 text-xs text-(--ink-900)"
          >
            <option value="">Semua verifikasi</option>
            <option value="1">Terverifikasi</option>
            <option value="0">Belum verifikasi</option>
          </select>
        </div>
      </UiCard>

      <!-- Table -->
      <UiCard padding="none" class="overflow-hidden">
        <div v-if="loading && users.length === 0" class="p-8 text-center text-xs text-(--ink-500)">
          Memuat daftar akun...
        </div>

        <div v-else-if="users.length === 0" class="p-8 text-center text-xs text-(--ink-500)">
          Tidak ada akun yang cocok dengan filter pencarian.
        </div>

        <div v-else class="overflow-x-auto">
          <table class="w-full text-left text-xs border-collapse">
            <thead class="border-b border-(--border) bg-[#fafbf5] text-(--ink-500) uppercase tracking-wide text-[11px]">
              <tr>
                <th class="px-5 py-3 font-semibold">Pengguna</th>
                <th class="px-4 py-3 font-semibold">Role</th>
                <th class="px-4 py-3 font-semibold">Verifikasi</th>
                <th class="px-4 py-3 font-semibold">Aplikasi / DB</th>
                <th class="px-4 py-3 font-semibold">Terdaftar</th>
                <th class="px-5 py-3 font-semibold text-right">Aksi</th>
              </tr>
            </thead>
            <tbody class="divide-y divide-(--border) bg-(--card)">
              <tr v-for="u in users" :key="u.id" class="hover:bg-[#fafbf5]/70">
                <td class="px-5 py-3">
                  <div class="font-semibold text-(--ink-900)">
                    {{ u.name }}
                    <span v-if="u.id === authStore.user?.id" class="ml-1 text-[10px] font-mono text-(--ink-500)">(Anda)</span>
                  </div>
                  <div class="font-mono text-[11px] text-(--ink-500)">{{ u.email }}</div>
                </td>
                <td class="px-4 py-3">
                  <UiBadge :variant="u.role === 'admin' ? 'info' : 'neutral'" mono>
                    {{ u.role }}
                  </UiBadge>
                </td>
                <td class="px-4 py-3">
                  <UiBadge :variant="u.is_verified ? 'success' : 'warning'">
                    {{ u.is_verified ? 'Terverifikasi' : 'Belum verifikasi' }}
                  </UiBadge>
                </td>
                <td class="px-4 py-3 font-mono text-(--ink-700) tabular-nums">
                  {{ u.applications_count }} / 3 app · {{ u.databases_count }} DB
                </td>
                <td class="px-4 py-3 font-mono text-[11px] text-(--ink-500) whitespace-nowrap">
                  {{ formatDate(u.created_at) }}
                </td>
                <td class="px-5 py-3 text-right">
                  <div class="inline-flex items-center gap-1.5">
                    <UiButton variant="outline" size="sm" @click="openEdit(u)">
                      <Pencil class="h-3.5 w-3.5" aria-hidden="true" />
                      <span>Edit</span>
                    </UiButton>
                    <UiButton
                      variant="danger"
                      size="sm"
                      :disabled="u.id === authStore.user?.id"
                      :title="u.id === authStore.user?.id ? 'Tidak dapat menghapus akun sendiri' : 'Hapus akun'"
                      @click="requestDelete(u)"
                    >
                      <Trash2 class="h-3.5 w-3.5" aria-hidden="true" />
                    </UiButton>
                  </div>
                </td>
              </tr>
            </tbody>
          </table>
        </div>
      </UiCard>
    </section>

    <UiDrawer
      :open="drawerOpen"
      :title="drawerTitle"
      :subtitle="editingUser ? editingUser.email : 'Isi detail akun baru'"
      @close="drawerOpen = false"
    >
      <form id="admin-user-form" class="space-y-4" @submit.prevent="handleSubmit">
        <div
          v-if="formError"
          role="alert"
          class="rounded-md border border-(--status-error-text)/35 bg-(--status-error-bg) px-3 py-2 text-xs font-medium text-(--status-error-text)"
        >
          {{ formError }}
        </div>

        <UiInput
          v-model="form.name"
          label="Nama lengkap"
          name="user_name"
          placeholder="Contoh: Budi Santoso"
          required
        />

        <UiInput
          v-model="form.email"
          label="Email"
          name="user_email"
          type="email"
          placeholder="budi@contoh.id"
          required
        />

        <UiInput
          v-model="form.password"
          :label="editingUser ? 'Kata sandi baru (opsional)' : 'Kata sandi'"
          name="user_password"
          type="password"
          :password-toggle="true"
          :placeholder="editingUser ? 'Kosongkan jika tidak ingin mengubah password' : 'Minimal 6 karakter'"
          :required="!editingUser"
        />

        <div class="space-y-1.5">
          <label for="user-role-select" class="block text-xs font-medium text-(--ink-900)">
            Role akun
          </label>
          <select
            id="user-role-select"
            v-model="form.role"
            class="h-10 w-full rounded-md border border-(--border) bg-(--card) px-3 text-sm text-(--ink-900)"
          >
            <option value="user">User (Pengguna Aplikasi)</option>
            <option value="admin">Admin (Pengelola Sistem)</option>
          </select>
        </div>

        <label class="flex items-center gap-2.5 rounded-md border border-(--border) bg-[#fafbf5] px-3.5 py-2.5 text-xs text-(--ink-900) cursor-pointer">
          <input
            v-model="form.is_verified"
            type="checkbox"
            class="h-4 w-4 rounded-sm border-(--border) accent-(--ink-900)"
          />
          <span>Email sudah terverifikasi (izinkan login langsung)</span>
        </label>
      </form>

      <template #footer>
        <UiButton variant="subtle" size="sm" :disabled="saving" @click="drawerOpen = false">
          Batal
        </UiButton>
        <UiButton type="submit" form="admin-user-form" variant="primary" size="sm" :loading="saving">
          {{ editingUser ? 'Simpan Perubahan' : 'Buat Akun' }}
        </UiButton>
      </template>
    </UiDrawer>

    <ActionConfirmDialog
      :open="confirmDeleteOpen"
      :title="`Hapus akun ${deletingUser?.name || ''}?`"
      :description="`Akun ${deletingUser?.email || ''} beserta seluruh aplikasi, container Docker, dan database miliknya akan dihapus permanen.`"
      confirm-label="Ya, hapus akun"
      confirm-variant="danger"
      :loading="deleting"
      @confirm="confirmDelete"
      @cancel="confirmDeleteOpen = false"
    />
  </DashboardLayout>
</template>
