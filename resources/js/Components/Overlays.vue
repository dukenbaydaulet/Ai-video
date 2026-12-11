<script setup>
import { onBeforeUnmount, onMounted, watch } from 'vue';
import Icon from './Icon.vue';
import { closeLightbox, lightbox } from '../lightbox.js';
import { toasts } from '../ui.js';

// Esc басқанда толық экранды жабу; ашық тұрғанда бет айналмайды.
const onKey = (e) => e.key === 'Escape' && closeLightbox();
onMounted(() => window.addEventListener('keydown', onKey));
onBeforeUnmount(() => {
    window.removeEventListener('keydown', onKey);
    document.body.classList.remove('no-scroll');
});
watch(lightbox, (v) => document.body.classList.toggle('no-scroll', !!v));
</script>

<template>
    <Transition name="fade">
        <div v-if="lightbox" class="overlay lightbox" @click.self="closeLightbox">
            <div class="lightbox-bar">
                <a v-if="lightbox.download" class="btn sm" :href="lightbox.download"><Icon name="download" :size="16" /> Жүктеп алу</a>
                <button class="btn sm icon-only" aria-label="Жабу" @click="closeLightbox"><Icon name="x" /></button>
            </div>
            <img v-if="lightbox.type === 'image'" :src="lightbox.url" alt="" />
            <video v-else :src="lightbox.url" controls autoplay playsinline></video>
        </div>
    </Transition>

    <div class="toasts" aria-live="polite">
        <TransitionGroup name="toast">
            <div v-for="t in toasts" :key="t.id" class="toast" :class="'tone-' + t.tone">
                <Icon :name="t.tone === 'bad' ? 'alert' : 'check'" :size="16" />
                <span>{{ t.message }}</span>
            </div>
        </TransitionGroup>
    </div>
</template>
