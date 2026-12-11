<script setup>
import { computed } from 'vue';
import Icon from './Icon.vue';
import Pill from './Pill.vue';
import { photoStatus, scoreTone } from '../ui.js';
import { openImage } from '../lightbox.js';

const props = defineProps({
    photo: Object,
    title: String,
    working: Boolean,
    canRegenerate: { type: Boolean, default: true },
});
const emit = defineEmits(['regenerate']);

const generated = computed(() => props.photo.kind !== 'original');
const busy = computed(() => ['pending', 'generated'].includes(props.photo.status));
const showImage = computed(() => props.photo.url && !(props.working && props.photo.status === 'pending'));
</script>

<template>
    <figure class="tile">
        <button type="button" class="tile-img" :disabled="!showImage" :aria-label="`${title}: үлкейту`" @click="openImage(photo.url, photo.download)">
            <img v-if="showImage" :src="photo.url" alt="" loading="lazy" />
            <span v-else class="placeholder">
                <span v-if="working" class="spinner"></span>
                <Icon v-else name="image" :size="26" />
                {{ working ? 'Жасалып жатыр…' : 'Кезекте' }}
            </span>
            <span v-if="photo.review" class="tile-score" :class="scoreTone(photo.review.score)">{{ photo.review.score }}</span>
        </button>
        <figcaption class="tile-meta">
            <div class="tile-head">
                <b>{{ title }}</b>
                <Pill v-if="generated" :map="photoStatus" :value="photo.status" />
            </div>
            <template v-if="photo.review">
                <p v-if="photo.review.summary" class="small muted">{{ photo.review.summary }}</p>
                <ul v-if="photo.review.issues?.length" class="issues small">
                    <li v-for="(i, k) in photo.review.issues" :key="k">{{ i }}</li>
                </ul>
                <p class="small faint">{{ photo.attempts }}-әрекет</p>
            </template>
            <details v-if="photo.history?.length" class="history">
                <summary>Алдыңғы нұсқалар ({{ photo.history.length }})</summary>
                <div class="history-row">
                    <button v-for="(h, k) in photo.history" :key="k" type="button" class="history-thumb"
                            :title="h.review?.issues?.join('; ')" @click="openImage(h.url)">
                        <img :src="h.url" alt="" loading="lazy" />
                    </button>
                </div>
            </details>
            <div v-if="generated" class="tile-actions">
                <button v-if="canRegenerate" type="button" class="btn sm" :disabled="busy" @click="emit('regenerate', photo)">
                    <Icon name="refresh" :size="15" /> Қайта жасау
                </button>
                <a v-if="photo.download && showImage" class="btn sm ghost icon-only" :href="photo.download" title="Жүктеп алу" aria-label="Жүктеп алу">
                    <Icon name="download" :size="15" />
                </a>
            </div>
        </figcaption>
    </figure>
</template>
