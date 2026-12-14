export const appName = import.meta.env.VITE_APP_NAME || 'ChunkNorris';

// VITE_API_URL is the Laravel origin in the repository's root .env.
const origin = import.meta.env.VITE_API_URL || 'http://localhost:8000';
export const apiBaseUrl = origin.replace(/\/+$/, '') + '/api';
