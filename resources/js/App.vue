<script setup>
import { onMounted } from 'vue';
import { UiToastContainer } from '@/components/ui';
import { useAuthStore } from '@/stores/auth';

const authStore = useAuthStore();
onMounted(() => authStore.fetchMe());
</script>

<template>
  <RouterView />
  <UiToastContainer />
</template>