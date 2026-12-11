<script setup>
import { computed, ref, watch } from 'vue';
import Icon from './Icon.vue';
import Pill from './Pill.vue';
import { sceneStatus, scoreTone } from '../ui.js';
import { openImage } from '../lightbox.js';

const props = defineProps({
    scene: Object,
    aspect: String,
    activeTask: String, // ағымдағы агент осы кадрмен жұмыс істеп жатса
});
const emit = defineEmits(['regenerate']);

const tall = computed(() => props.aspect === '9:16');
const selected = ref(null); // таңдалған видео нұсқасының индексі
watch(() => props.scene.videos.length, () => (selected.value = null));
const currentIndex = computed(() => selected.value ?? props.scene.videos.length - 1);
const current = computed(() => props.scene.videos[currentIndex.value] || null);

const busy = computed(() => ['prompted', 'framed', 'video_generated'].includes(props.scene.status) || !!props.activeTask);
const videoWaiting = computed(() => !current.value && busy.value && ['ready', 'video_generated'].includes(props.scene.status));

const copied = ref(false);
async function copyPrompt() {
    const text = props.scene.prompt || '';
    try {
        await navigator.clipboard.writeText(text);
    } catch {
        // http:// (localhost емес) мекенжайда clipboard API жоқ: ескі тәсіл.
        const ta = document.createElement('textarea');
        ta.value = text;
        ta.style.position = 'fixed';
        ta.style.opacity = '0';
        document.body.appendChild(ta);
        ta.select();
        document.execCommand('copy');
        ta.remove();
    }
    copied.value = true;
    setTimeout(() => (copied.value = false), 1500);
}
</script>

<template>
    <article class="scene-card" :class="{ active: activeTask }">
        <header class="scene-head">
            <span class="scene-num">{{ scene.number }}</span>
            <div class="scene-title">
                <h3>{{ scene.title || 'Кадр ' + scene.number }}</h3>
                <div class="scene-meta">
                    <span><Icon name="clock" :size="13" /> {{ scene.duration }} с</span>
                    <span><Icon name="users" :size="13" /> {{ scene.characters.join(', ') || 'кейіпкерсіз' }}</span>
                    <span v-if="scene.location"><Icon name="pin" :size="13" /> {{ scene.location }}</span>
                </div>
            </div>
            <Pill :map="sceneStatus" :value="scene.status" />
        </header>

        <div v-if="activeTask" class="scene-now"><span class="spinner xs"></span>{{ activeTask }}</div>

        <div class="scene-body" :class="{ tall }">
            <!-- Медиа: видео және бастапқы кадр -->
            <div class="scene-media">
                <div class="player" :class="{ tall }">
                    <video v-if="current" :key="current.url" :src="current.url" controls preload="metadata" playsinline></video>
                    <div v-else class="placeholder">
                        <span v-if="videoWaiting" class="spinner"></span>
                        <Icon v-else name="video" :size="30" />
                        {{ videoWaiting ? 'Видео жасалып жатыр…' : 'Видео әлі жоқ' }}
                    </div>
                </div>

                <div v-if="scene.videos.length" class="versions-bar">
                    <div class="versions" role="tablist" aria-label="Видео нұсқалары">
                        <button v-for="(v, i) in scene.videos" :key="i" type="button" class="version" :class="{ on: currentIndex === i }"
                                role="tab" :aria-selected="currentIndex === i" @click="selected = i">
                            v{{ v.version }}
                            <span v-if="v.review" :class="v.review.passed ? 'tone-ok' : 'tone-bad'">
                                <Icon :name="v.review.passed ? 'check' : 'x'" :size="12" />{{ v.review.score }}
                            </span>
                            <span v-else class="spinner xs"></span>
                        </button>
                    </div>
                    <a v-if="current" class="btn sm primary" :href="current.download"><Icon name="download" :size="15" /> Видеоны жүктеу</a>
                </div>

                <div class="frame-row">
                    <button type="button" class="frame-thumb" :class="{ tall }" :disabled="!scene.frame_url" aria-label="Бастапқы кадрды үлкейту" @click="openImage(scene.frame_url)">
                        <img v-if="scene.frame_url" :src="scene.frame_url" alt="" loading="lazy" />
                        <span v-else class="placeholder">
                            <span v-if="scene.status === 'prompted'" class="spinner xs"></span>
                            <Icon v-else name="image" :size="20" />
                        </span>
                    </button>
                    <div class="frame-info">
                        <h4>Бастапқы кадр <span v-if="scene.frame_attempts > 1" class="faint">· {{ scene.frame_attempts }} әрекет</span></h4>
                        <p v-if="scene.frame_description" class="small muted clamp-3">{{ scene.frame_description }}</p>
                        <p v-else class="small faint">{{ scene.status === 'prompted' ? 'Сурет жасалып жатыр…' : 'Әлі жасалған жоқ.' }}</p>
                    </div>
                </div>
            </div>

            <!-- Мәтін: сахна, промпт, тексерушілер -->
            <div class="scene-info">
                <section class="box">
                    <h4>Сахна</h4>
                    <p>{{ scene.description }}</p>
                    <p v-if="scene.action && scene.action !== scene.description" class="small muted">Әрекет: {{ scene.action }}</p>
                    <p v-if="scene.dialogue" class="small quote"><Icon name="chat" :size="13" /> {{ scene.dialogue }}</p>
                    <p v-if="scene.camera" class="small muted"><Icon name="camera" :size="13" /> {{ scene.camera }}</p>
                    <p v-if="scene.user_note" class="note small"><b>Сіздің ескертуіңіз:</b> {{ scene.user_note }}</p>
                </section>

                <section class="box">
                    <div class="box-head">
                        <h4>Видео промпт <span class="faint">(EN)</span></h4>
                        <button v-if="scene.prompt" type="button" class="btn xs ghost" @click="copyPrompt">
                            <Icon :name="copied ? 'check' : 'copy'" :size="13" /> {{ copied ? 'Көшірілді' : 'Көшіру' }}
                        </button>
                    </div>
                    <p v-if="scene.prompt" class="mono pre prompt-text">{{ scene.prompt }}</p>
                    <p v-else class="small faint">Промпт-жазушы әлі жазған жоқ.</p>
                    <details v-if="scene.prompt_review?.changed && scene.original_prompt" class="history">
                        <summary>Түзетуге дейінгі нұсқа</summary>
                        <p class="mono pre muted prompt-text">{{ scene.original_prompt }}</p>
                    </details>
                </section>

                <section v-if="scene.prompt_review" class="box">
                    <h4>Промпт-тексеруші</h4>
                    <p class="small review-line">
                        <span :class="scene.prompt_review.approved ? 'tone-ok' : 'tone-warn'">
                            <Icon :name="scene.prompt_review.approved ? 'check' : 'pen'" :size="13" />
                            {{ scene.prompt_review.approved ? 'Мақұлданды' : 'Түзетілді' }}
                        </span>
                        <span v-if="scene.prompt_review.changed" class="muted">промпт жақсартылды</span>
                        <span v-if="!scene.prompt_review.frame_ok" class="tone-warn">кадр суретінде ескерту бар</span>
                    </p>
                    <p v-if="scene.prompt_review.summary" class="small muted">{{ scene.prompt_review.summary }}</p>
                    <ul v-if="scene.prompt_review.issues?.length" class="issues small">
                        <li v-for="(i, k) in scene.prompt_review.issues" :key="k">{{ i }}</li>
                    </ul>
                </section>

                <section v-if="current?.review" class="box">
                    <h4>Видео-тексеруші · v{{ current.version }}</h4>
                    <p class="small review-line">
                        <span class="score" :class="scoreTone(current.review.score)">{{ current.review.score }}/100</span>
                        <span :class="current.review.passed ? 'tone-ok' : 'tone-bad'">{{ current.review.passed ? 'Мақұлданды' : 'Қайта жасауға жіберілді' }}</span>
                    </p>
                    <p v-if="current.review.summary" class="small muted">{{ current.review.summary }}</p>
                    <ul v-if="current.review.issues?.length" class="issues small">
                        <li v-for="(i, k) in current.review.issues" :key="k">{{ i }}</li>
                    </ul>
                    <p v-if="current.review.fix_instructions && !current.review.passed" class="small mono muted">Түзету нұсқауы: {{ current.review.fix_instructions }}</p>
                </section>
                <section v-else-if="current" class="box small tone-work"><span class="spinner xs"></span> Видео-тексеруші қарап жатыр…</section>
                <p v-if="current?.note" class="small faint">Бұл нұсқа мына нұсқаумен жасалды: {{ current.note }}</p>
            </div>
        </div>

        <footer class="scene-actions">
            <span class="small faint">Қайта жасау:</span>
            <button type="button" class="btn sm" :disabled="busy || !scene.prompt" title="Промпт пен бастапқы кадр сақталады" @click="emit('regenerate', scene, 'video')">
                <Icon name="refresh" :size="15" /> Тек видео
            </button>
            <button type="button" class="btn sm" :disabled="busy || !scene.prompt" title="Бастапқы кадр суреті мен видео қайта жасалады" @click="emit('regenerate', scene, 'frame')">
                <Icon name="image" :size="15" /> Кадр + видео
            </button>
            <button type="button" class="btn sm" :disabled="busy" title="Промпт, кадр және видео қайта жасалады" @click="emit('regenerate', scene, 'full')">
                <Icon name="prompt" :size="15" /> Бәрін басынан
            </button>
        </footer>
    </article>
</template>
