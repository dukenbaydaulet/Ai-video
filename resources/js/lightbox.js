import { ref } from 'vue';

// Суретті/видеоны толық экранда ашу.
export const lightbox = ref(null); // { type: 'image'|'video', url }
export const openImage = (url) => url && (lightbox.value = { type: 'image', url });
export const openVideo = (url) => url && (lightbox.value = { type: 'video', url });
export const closeLightbox = () => (lightbox.value = null);
