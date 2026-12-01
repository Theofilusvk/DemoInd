import axios from 'axios';

export const TOKEN_KEY = 'demoind_auth_token';

// Satu instance axios buat semua request ke backend Laravel (/api/...)
export const http = axios.create({
    baseURL: '/api',
    headers: {
        Accept: 'application/json',
    },
});

// Otomatis tempel Bearer token Sanctum kalau user sudah login
http.interceptors.request.use((config) => {
    const token = sessionStorage.getItem(TOKEN_KEY);
    if (token) {
        config.headers.Authorization = `Bearer ${token}`;
    }
    return config;
});

// Kalau server balas 401 (token hangus/invalid), bersihkan token lokal
http.interceptors.response.use(
    (response) => response,
    (error) => {
        if (error.response?.status === 401) {
            sessionStorage.removeItem(TOKEN_KEY);
        }
        return Promise.reject(error);
    },
);