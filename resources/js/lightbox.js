import { ref } from 'vue';

// Суретті/видеоны толық экранда ашу.
export const lightbox = ref(null); // { type: 'image'|'video', url, download }
export const openImage = (url, download = null) => url && (lightbox.value = { type: 'image', url, download });
export const openVideo = (url, download = null) => url && (lightbox.value = { type: 'video', url, download });
export const closeLightbox = () => (lightbox.value = null);
