<script setup>
import { Head, Link, router } from '@inertiajs/vue3';
import { computed, nextTick, onBeforeUnmount, onMounted, reactive, ref, watch } from 'vue';
import TopBar from '../../Components/TopBar.vue';
import Pill from '../../Components/Pill.vue';
import PhotoTile from '../../Components/PhotoTile.vue';
import SceneCard from '../../Components/SceneCard.vue';
import { agentIcons, agentNames, agentState, projectStatus } from '../../ui.js';
import { lightbox, closeLightbox, openImage } from '../../lightbox.js';

const props = defineProps({ initial: Object });

const s = reactive({ ...props.initial, logs: [...props.initial.logs] });
const p = computed(() => s.project);
const running = computed(() => p.value.status === 'running');
const tab = ref(props.initial.scenes.length ? 'scenes' : 'log');
const logFilter = ref(null);
const lastLogId = computed(() => (s.logs.length ? s.logs[s.logs.length - 1].id : 0));

// ---------------------------------------------------------------- тірі жаңарту
let timer = null;
let inflight = false;
async function poll() {
    if (inflight) return;
    inflight = true;
    try {
        const res = await fetch(`/projects/${p.value.id}/state?after=${lastLogId.value}`, { headers: { Accept: 'application/json' } });
        if (res.ok) {
            const data = await res.json();
            const { logs, ...rest } = data;
            Object.assign(s, rest);
            if (logs.length) {
                s.logs.push(...logs);
                if (s.logs.length > 1500) s.logs.splice(0, s.logs.length - 1500);
                scrollLog();
            }
        }
    } finally {
        inflight = false;
    }
}
function schedule() {
    clearTimeout(timer);
    timer = setTimeout(async () => {
        await poll();
        schedule();
    }, running.value ? 2500 : 8000);
}
onMounted(() => {
    schedule();
    scrollLog();
});
onBeforeUnmount(() => clearTimeout(timer));

// Inertia арқылы әрекет жасағаннан кейін бірден жаңарту.
function act(url, data = {}) {
    router.post(url, data, { preserveScroll: true, preserveState: true, onFinish: () => poll() });
}
const start = () => act(`/projects/${p.value.id}/start`);
const pause = () => act(`/projects/${p.value.id}/pause`);
function destroy() {
    if (confirm('Жобаны барлық файлдарымен бірге жою керек пе?')) router.delete(`/projects/${p.value.id}`);
}

// ---------------------------------------------------------------- қайта жасау диалогы
const dialog = ref(null); // { kind: 'scene'|'photo', target, mode, note }
const modeText = {
    video: 'Видеоны қайта жасау (промпт пен кадр сақталады)',
    frame: 'Бастапқы кадр суретін және видеоны қайта жасау',
    full: 'Промпттан бастап бәрін қайта жасау',
};
function regenScene(scene, mode) {
    dialog.value = { kind: 'scene', target: scene, mode, note: '' };
}
function regenPhoto(photo) {
    dialog.value = { kind: 'photo', target: photo, note: '' };
}
function confirmDialog() {
    const d = dialog.value;
    if (d.kind === 'scene') act(`/projects/${p.value.id}/scenes/${d.target.id}/regenerate`, { mode: d.mode, note: d.note });
    else act(`/projects/${p.value.id}/photos/${d.target.id}/regenerate`, { note: d.note });
    dialog.value = null;
}

// ---------------------------------------------------------------- көмекшілер
const agentPercent = (a) => (a.total ? Math.round((a.done / a.total) * 100) : 0);
const sceneTask = (scene) =>
    running.value && p.value.current_task?.startsWith(`Кадр ${scene.number}:`) ? p.value.current_task : null;
const photoWorking = (photo) => running.value && ['photo', 'photo_review'].includes(p.value.current_agent) &&
    (photo.status === 'pending' || photo.status === 'generated') && isNextPhoto(photo);
function isNextPhoto(photo) {
    // Конвейер алдымен жақсартуды, кейін ракурстарды id реті бойынша өңдейді.
    const queue = [...s.enhanced, ...s.characters.flatMap((c) => c.angles)].filter((x) => ['pending', 'generated'].includes(x.status));
    return queue[0]?.id === photo.id;
}
const originalIndex = (id) => s.originals.findIndex((o) => o.id === id) + 1;
const doneScenes = computed(() => s.scenes.filter((x) => ['done', 'warning'].includes(x.status)).length);
const hasVideos = computed(() => s.scenes.some((x) => x.video_url));
const filteredLogs = computed(() => (logFilter.value ? s.logs.filter((l) => l.agent === logFilter.value) : s.logs));
const recentLogs = computed(() => s.logs.slice(-5).reverse());

const logBox = ref(null);
function scrollLog() {
    nextTick(() => {
        const el = logBox.value;
        if (el && el.scrollHeight - el.scrollTop - el.clientHeight < 140) el.scrollTop = el.scrollHeight;
    });
}
watch(tab, (t) => t === 'log' && nextTick(() => logBox.value && (logBox.value.scrollTop = logBox.value.scrollHeight)));
function filterAgent(key) {
    logFilter.value = logFilter.value === key ? null : key;
    tab.value = 'log';
}
</script>

<template>
    <Head :title="p.title" />
    <TopBar>
        <Link href="/" class="btn sm ghost">← Жобалар</Link>
    </TopBar>

    <main class="container grid" style="gap: 20px">
        <!-- Тақырып және басқару -->
        <section class="row" style="justify-content: space-between; align-items: flex-start">
            <div class="stack" style="gap: 6px">
                <div class="row">
                    <h1>{{ p.title }}</h1>
                    <Pill :map="projectStatus" :value="p.status" />
                </div>
                <p v-if="p.logline" class="muted">{{ p.logline }}</p>
                <p class="muted small">{{ p.created_at }} · {{ p.aspect_ratio }} · {{ p.resolution }} · {{ doneScenes }}/{{ s.scenes.length }} кадр дайын</p>
            </div>
            <div class="row">
                <button v-if="running" class="btn" @click="pause">⏸ Тоқтату</button>
                <button v-else-if="p.status !== 'completed'" class="btn primary" @click="start">
                    {{ p.status === 'draft' ? '▶ Іске қосу' : '▶ Жалғастыру' }}
                </button>
                <a v-if="hasVideos" class="btn" :href="p.zip_url">⬇ Барлық видео (ZIP)</a>
                <button class="btn danger ghost" @click="destroy">Жою</button>
            </div>
        </section>

        <div v-if="p.status === 'failed'" class="banner bad">
            <span>⛔</span>
            <div>
                <b>Жұмыс қатемен тоқтады.</b> {{ p.error }}<br />
                <span class="small">Себебін түзетіп (API кілті, лимит, желі), «Жалғастыру» батырмасын басыңыз — дайын нәтижелер сақталады, жұмыс тоқтаған жерінен жалғасады.</span>
            </div>
        </div>
        <div v-else-if="p.status === 'completed'" class="banner info">
            <span>🎉</span>
            <div>Барлық кадр дайын. Видеоларды жеке-жеке немесе ZIP түрінде жүктеп алыңыз. Кез келген кадрды қайта жасауға болады.</div>
        </div>

        <!-- Агенттер -->
        <section class="agents">
            <div v-for="(a, i) in s.agents" :key="a.key" class="agent" :class="[a.state, { filtered: logFilter === a.key }]"
                 title="Журналды осы агент бойынша сүзу" @click="filterAgent(a.key)">
                <span class="num">{{ i + 1 }}</span>
                <span class="icon">{{ agentIcons[a.key] }}</span>
                <span class="name">{{ a.name }}</span>
                <Pill :map="agentState" :value="a.state" style="align-self: flex-start" />
                <span v-if="a.task" class="task">{{ a.task }}</span>
                <span v-else class="small muted">{{ a.total ? `${a.done}/${a.total}` : '—' }}<template v-if="a.note"> · {{ a.note }}</template></span>
                <div class="bar"><i :style="{ width: agentPercent(a) + '%' }"></i></div>
            </div>
        </section>

        <!-- Соңғы оқиғалар -->
        <section v-if="recentLogs.length" class="panel" style="padding: 10px 12px">
            <div v-for="l in recentLogs" :key="l.id" class="log-row" :class="l.level" style="padding: 3px 8px">
                <span class="t">{{ l.time }}</span>
                <span class="a">{{ agentIcons[l.agent] }} {{ agentNames[l.agent] || l.agent }}</span>
                <span class="m">{{ l.message }}</span>
            </div>
        </section>

        <!-- Қойындылар -->
        <section>
            <nav class="tabs">
                <button class="tab" :class="{ active: tab === 'scenes' }" @click="tab = 'scenes'">🎬 Кадрлар<span class="count">{{ s.scenes.length }}</span></button>
                <button class="tab" :class="{ active: tab === 'photos' }" @click="tab = 'photos'">📸 Фотолар<span class="count">{{ s.enhanced.length + s.characters.reduce((n, c) => n + c.angles.length, 0) }}</span></button>
                <button class="tab" :class="{ active: tab === 'script' }" @click="tab = 'script'">✍️ Сценарий</button>
                <button class="tab" :class="{ active: tab === 'log' }" @click="tab = 'log'">📜 Журнал<span class="count">{{ s.logs.length }}</span></button>
            </nav>

            <!-- Кадрлар -->
            <div v-if="tab === 'scenes'" class="grid">
                <div v-if="!s.scenes.length" class="panel muted">Сценарист кадрларды әлі дайындаған жоқ.</div>
                <SceneCard v-for="scene in s.scenes" :key="scene.id" :scene="scene" :aspect="p.aspect_ratio"
                           :active-task="sceneTask(scene)" @regenerate="regenScene" />
            </div>

            <!-- Фотолар -->
            <div v-else-if="tab === 'photos'" class="grid" style="gap: 20px">
                <section class="panel">
                    <div class="panel-head"><h2>Жүктелген фотолар және жақсартылған нұсқалары</h2></div>
                    <div class="grid media-grid">
                        <template v-for="(o, i) in s.originals" :key="o.id">
                            <PhotoTile :photo="o" :title="`Түпнұсқа #${i + 1}`" />
                            <PhotoTile v-for="e in s.enhanced.filter((x) => x.source_photo_id === o.id)" :key="e.id"
                                       :photo="e" :title="`Жақсартылған #${i + 1}`" :working="photoWorking(e)" @regenerate="regenPhoto" />
                        </template>
                    </div>
                </section>

                <section v-for="c in s.characters" :key="c.id" class="panel">
                    <div class="character">
                        <div class="stack">
                            <h2>{{ c.name }}</h2>
                            <p v-if="c.description">{{ c.description }}</p>
                            <p v-if="c.appearance" class="small muted mono">{{ c.appearance }}</p>
                            <p class="small muted">Түпнұсқа фотолар: {{ c.photo_ids.map((id) => '#' + originalIndex(id)).join(', ') || 'жоқ' }}</p>
                        </div>
                        <div class="grid media-grid">
                            <PhotoTile v-for="a in c.angles" :key="a.id" :photo="a" :title="a.angle_label + ' ракурс'"
                                       :working="photoWorking(a)" @regenerate="regenPhoto" />
                            <div v-if="!c.angles.length" class="muted small">Бұл кейіпкерге фото тағайындалмаған — ракурс жасалмайды.</div>
                        </div>
                    </div>
                </section>
                <div v-if="!s.characters.length" class="panel muted">Кейіпкерлер сценарист жұмысынан кейін пайда болады.</div>
            </div>

            <!-- Сценарий -->
            <div v-else-if="tab === 'script'" class="grid" style="grid-template-columns: repeat(auto-fit, minmax(340px, 1fr))">
                <section class="panel stack">
                    <h2>Сіздің сценарийіңіз</h2>
                    <p class="pre">{{ p.script }}</p>
                </section>
                <section class="panel stack">
                    <h2>Толықтырылған сценарий</h2>
                    <p v-if="p.style" class="small muted">Стиль: <span class="mono">{{ p.style }}</span></p>
                    <p v-if="p.expanded_script" class="pre">{{ p.expanded_script }}</p>
                    <p v-else class="muted">Сценарист әлі жұмыс істеп жатыр…</p>
                </section>
            </div>

            <!-- Журнал -->
            <div v-else class="panel">
                <div class="panel-head">
                    <h2>Агенттер журналы</h2>
                    <span class="spacer"></span>
                    <select v-model="logFilter" style="width: auto">
                        <option :value="null">Барлық агент</option>
                        <option v-for="(name, key) in agentNames" :key="key" :value="key">{{ agentIcons[key] }} {{ name }}</option>
                    </select>
                </div>
                <div ref="logBox" class="log">
                    <div v-for="l in filteredLogs" :key="l.id" class="log-row" :class="l.level">
                        <span class="t">{{ l.time }}</span>
                        <span class="a">{{ agentIcons[l.agent] }} {{ agentNames[l.agent] || l.agent }}</span>
                        <span class="m">{{ l.message }}</span>
                    </div>
                    <p v-if="!filteredLogs.length" class="muted">Жазба жоқ.</p>
                </div>
            </div>
        </section>
    </main>

    <!-- Толық экран -->
    <div v-if="lightbox" class="overlay" @click.self="closeLightbox">
        <button class="btn close" @click="closeLightbox">✕</button>
        <img v-if="lightbox.type === 'image'" :src="lightbox.url" alt="" />
        <video v-else :src="lightbox.url" controls autoplay></video>
    </div>

    <!-- Қайта жасау диалогы -->
    <div v-if="dialog" class="overlay" @click.self="dialog = null">
        <form class="dialog stack" @submit.prevent="confirmDialog">
            <h2 v-if="dialog.kind === 'scene'">Кадр {{ dialog.target.number }}: қайта жасау</h2>
            <h2 v-else>Суретті қайта жасау</h2>
            <template v-if="dialog.kind === 'scene'">
                <label v-for="(text, m) in modeText" :key="m" class="row small" style="cursor: pointer">
                    <input v-model="dialog.mode" type="radio" :value="m" /> {{ text }}
                </label>
            </template>
            <label class="field">
                Ескерту (міндетті емес)
                <span class="hint">Не өзгеруі керек? Мысалы: «камера баяу жақындасын», «кейіпкер күлімдесін». Агенттер осыны ескереді.</span>
                <textarea v-model="dialog.note" rows="4"></textarea>
            </label>
            <div class="row" style="justify-content: flex-end">
                <button type="button" class="btn ghost" @click="dialog = null">Болдырмау</button>
                <button type="submit" class="btn primary">↻ Қайта жасау</button>
            </div>
        </form>
    </div>
</template>
