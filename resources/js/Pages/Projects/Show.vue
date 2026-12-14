<script setup>
import { Head, Link, router } from '@inertiajs/vue3';
import { computed, nextTick, onBeforeUnmount, onMounted, reactive, ref, watch } from 'vue';
import TopBar from '../../Components/TopBar.vue';
import Overlays from '../../Components/Overlays.vue';
import Icon from '../../Components/Icon.vue';
import Pill from '../../Components/Pill.vue';
import PhotoTile from '../../Components/PhotoTile.vue';
import SceneCard from '../../Components/SceneCard.vue';
import AgentPipeline from '../../Components/AgentPipeline.vue';
import LogList from '../../Components/LogList.vue';
import { agentIcons, agentNames, money, moneyTitle, projectStatus, toast } from '../../ui.js';

const props = defineProps({ initial: Object });

const s = reactive({ ...props.initial, logs: [...props.initial.logs] });
const p = computed(() => s.project);
const running = computed(() => p.value.status === 'running');
const tab = ref(props.initial.scenes.length ? 'scenes' : 'log');
const logFilter = ref(null);
const problemsOnly = ref(false);
const lastLogId = computed(() => (s.logs.length ? s.logs[s.logs.length - 1].id : 0));

// ---------------------------------------------------------------- тірі жаңарту
let timer = null;
let inflight = false;
let alive = true;
async function poll() {
    if (inflight || !alive) return;
    inflight = true;
    try {
        const res = await fetch(`/projects/${p.value.id}/state?after=${lastLogId.value}`, { headers: { Accept: 'application/json' } });
        if (res.status === 404) {
            alive = false; // жоба басқа терезеде жойылған
            router.visit('/');
            return;
        }
        if (res.ok) {
            const { logs, ...rest } = await res.json();
            Object.assign(s, rest);
            if (logs.length) {
                s.logs.push(...logs);
                if (s.logs.length > 1500) s.logs.splice(0, s.logs.length - 1500);
                scrollLog();
            }
        }
    } catch {
        // желі уақытша үзілсе, келесі айналымда қайта тырысамыз
    } finally {
        inflight = false;
    }
}
function schedule() {
    clearTimeout(timer);
    if (!alive) return;
    timer = setTimeout(async () => {
        await poll();
        schedule();
    }, running.value ? 2500 : 8000);
}
onMounted(() => {
    schedule();
    scrollLog(true);
});
onBeforeUnmount(() => {
    alive = false;
    clearTimeout(timer);
});

// Inertia арқылы әрекет жасағаннан кейін бірден жаңарту.
const acting = ref(false);
function act(url, data = {}, done = null) {
    acting.value = true;
    router.post(url, data, {
        preserveScroll: true,
        preserveState: true,
        onSuccess: () => done && toast(done),
        onError: (errors) => toast(Object.values(errors)[0] || 'Әрекет орындалмады.', 'bad'),
        onFinish: () => {
            acting.value = false;
            poll();
        },
    });
}
const start = () => act(`/projects/${p.value.id}/start`, {}, p.value.status === 'draft' ? 'Жоба іске қосылды' : 'Жұмыс жалғастырылды');
const pause = () => act(`/projects/${p.value.id}/pause`, {}, 'Жоба тоқтатылды');
function destroy() {
    if (confirm(`«${p.value.title}» жобасын барлық суреті мен промптымен бірге жою керек пе? Мұны қайтару мүмкін емес.`)) {
        alive = false;
        clearTimeout(timer);
        router.delete(`/projects/${p.value.id}`);
    }
}

// ---------------------------------------------------------------- қайта жасау диалогы
const dialog = ref(null); // { kind: 'scene'|'photo', target, mode, note }
const modes = [
    { key: 'frame', icon: 'image', title: 'Тек кадр суреті', text: 'Промпт сақталады, бастапқы кадр суреті қайта жасалады.', needsPrompt: true },
    { key: 'full', icon: 'prompt', title: 'Промпт + кадр', text: 'Видео промпт пен бастапқы кадр суреті басынан жасалады.' },
];
const regenScene = (scene, mode) => (dialog.value = { kind: 'scene', target: scene, mode, note: '' });
const regenPhoto = (photo) => (dialog.value = { kind: 'photo', target: photo, note: '' });
function confirmDialog() {
    const d = dialog.value;
    if (d.kind === 'scene') {
        act(`/projects/${p.value.id}/scenes/${d.target.id}/regenerate`, { mode: d.mode, note: d.note }, `Кадр ${d.target.number} қайта жасауға қойылды`);
    } else {
        act(`/projects/${p.value.id}/photos/${d.target.id}/regenerate`, { note: d.note }, 'Сурет қайта жасауға қойылды');
    }
    dialog.value = null;
}
const onDialogKey = (e) => e.key === 'Escape' && (dialog.value = null);
onMounted(() => window.addEventListener('keydown', onDialogKey));
onBeforeUnmount(() => window.removeEventListener('keydown', onDialogKey));

// ---------------------------------------------------------------- көмекшілер
const progress = computed(() => {
    if (p.value.status === 'completed') return 100;
    const list = s.agents.filter((a) => a.total > 0);
    const total = list.reduce((n, a) => n + a.total, 0);
    if (!total) return 0;
    return Math.round((list.reduce((n, a) => n + Math.min(a.done, a.total), 0) / total) * 100);
});
const sceneTask = (scene) =>
    running.value && p.value.current_task?.startsWith(`Кадр ${scene.number}:`) ? p.value.current_task : null;
const photoQueue = computed(() =>
    [...s.enhanced, ...s.characters.flatMap((c) => c.angles)].filter((x) => ['pending', 'generated'].includes(x.status)),
);
// Конвейер алдымен жақсартуды, кейін ракурстарды id реті бойынша өңдейді.
const photoWorking = (photo) => running.value && ['photo', 'photo_review'].includes(p.value.current_agent) && photoQueue.value[0]?.id === photo.id;
const originalIndex = (id) => s.originals.findIndex((o) => o.id === id) + 1;
const enhancedOf = (o) => s.enhanced.filter((x) => x.source_photo_id === o.id);
const doneScenes = computed(() => s.scenes.filter((x) => x.status === 'ready').length);
const hasResults = computed(() => s.scenes.some((x) => x.prompt));
const photoCount = computed(() => s.enhanced.length + s.characters.reduce((n, c) => n + c.angles.length, 0));
const problemCount = computed(() => s.logs.filter((l) => l.level === 'error' || l.level === 'warning').length);
const filteredLogs = computed(() =>
    s.logs.filter((l) => (!logFilter.value || l.agent === logFilter.value) && (!problemsOnly.value || ['error', 'warning'].includes(l.level))),
);
const recentLogs = computed(() => s.logs.slice(-4).reverse());

const logBox = ref(null);
function scrollLog(force = false) {
    nextTick(() => {
        const el = logBox.value;
        if (el && (force || el.scrollHeight - el.scrollTop - el.clientHeight < 160)) el.scrollTop = el.scrollHeight;
    });
}
watch(tab, (t) => t === 'log' && scrollLog(true));
watch([logFilter, problemsOnly], () => scrollLog(true));
function filterAgent(key) {
    logFilter.value = logFilter.value === key ? null : key;
    tab.value = 'log';
}
</script>

<template>
    <Head :title="p.title" />
    <TopBar>
        <Link href="/" class="btn sm ghost"><Icon name="back" :size="16" /> <span class="hide-xs">Жобалар</span></Link>
    </TopBar>

    <main class="container page">
        <!-- Тақырып және басқару -->
        <section class="card project-hero">
            <div class="hero-main">
                <div class="hero-title">
                    <h1>{{ p.title }}</h1>
                    <Pill :map="projectStatus" :value="p.status" />
                </div>
                <p v-if="p.logline" class="muted">{{ p.logline }}</p>
                <div class="chips">
                    <span class="chip"><Icon name="clock" :size="13" /> {{ p.created_at }}</span>
                    <span class="chip">{{ p.aspect_ratio === '9:16' ? 'Тік 9:16' : 'Көлденең 16:9' }}</span>
                    <span class="chip"><Icon name="film" :size="13" /> {{ doneScenes }}/{{ s.scenes.length }} кадр дайын</span>
                    <span v-if="p.usage" class="chip" :title="moneyTitle(p.usage)">
                        <Icon name="coins" :size="13" />
                        <template v-if="p.usage.calls">{{ money(p.usage) }}<template v-if="p.usage.tokens"> · {{ Math.round(p.usage.tokens / 1000) }}K токен</template></template>
                        <template v-else>Шығын есебі жоқ</template>
                    </span>
                </div>
            </div>

            <div class="hero-actions">
                <button v-if="running" class="btn lg" :disabled="acting" @click="pause"><Icon name="pause" :size="16" /> Тоқтату</button>
                <button v-else-if="p.status !== 'completed'" class="btn lg primary" :disabled="acting" @click="start">
                    <Icon name="play" :size="16" /> {{ p.status === 'draft' ? 'Іске қосу' : 'Жалғастыру' }}
                </button>
                <a v-if="hasResults" class="btn lg" :href="p.zip_url"><Icon name="archive" :size="16" /> Кадрлар мен промпттар (ZIP)</a>
                <button class="btn lg ghost danger icon-only" title="Жобаны жою" aria-label="Жобаны жою" @click="destroy"><Icon name="trash" :size="17" /></button>
            </div>

            <div class="hero-progress">
                <div class="progress-head">
                    <span v-if="running && p.current_task" class="now"><span class="spinner xs"></span>
                        <span><b>{{ agentNames[p.current_agent] || 'Жүйе' }}:</b> {{ p.current_task }}</span></span>
                    <span v-else-if="running" class="now"><span class="spinner xs"></span> Келесі қадам дайындалып жатыр…</span>
                    <span v-else-if="p.status === 'completed'" class="now tone-ok"><Icon name="check" :size="15" /> Барлық кадр дайын</span>
                    <span v-else-if="p.status === 'draft'" class="now muted">Жоба әлі іске қосылмаған</span>
                    <span v-else-if="p.status === 'paused'" class="now tone-warn"><Icon name="pause" :size="14" /> Тоқтатылған: жалғастыру үшін «Жалғастыру» батырмасын басыңыз</span>
                    <span v-else-if="p.status === 'failed'" class="now tone-bad"><Icon name="alert" :size="15" /> Қатемен тоқтады</span>
                    <b class="progress-pct">{{ progress }}%</b>
                </div>
                <div class="bar lg" :class="{ live: running }"><i :style="{ width: progress + '%' }"></i></div>
            </div>
        </section>

        <div v-if="p.status === 'failed'" class="banner bad">
            <Icon name="alert" :size="20" />
            <div>
                <b>Жұмыс қатемен тоқтады.</b> <span class="break">{{ p.error }}</span>
                <p class="small">Себебін түзетіп (API кілті, лимит, желі), «Жалғастыру» батырмасын басыңыз. Дайын нәтижелер сақталады, жұмыс тоқтаған жерінен жалғасады.</p>
            </div>
        </div>
        <div v-else-if="p.status === 'completed'" class="banner ok">
            <Icon name="sparkles" :size="20" />
            <div>Барлық кадр дайын. Әр кадрдың суреті мен видео промптын жүктеп алып, видео сервисінде видео жасаңыз. Барлығын ZIP түрінде де жүктеуге болады.</div>
        </div>

        <!-- Агенттер -->
        <section class="section">
            <div class="section-head">
                <h2>Агенттер</h2>
                <span class="small faint hide-xs">Агентті бассаңыз, журнал соның жазбаларымен сүзіледі</span>
            </div>
            <AgentPipeline :agents="s.agents" :active="logFilter" @select="filterAgent" />
        </section>

        <!-- Соңғы оқиғалар -->
        <section v-if="recentLogs.length && tab !== 'log'" class="card activity">
            <div class="section-head">
                <h2>Соңғы оқиғалар</h2>
                <button class="btn xs ghost" @click="tab = 'log'">Толық журнал <Icon name="arrowRight" :size="13" /></button>
            </div>
            <LogList :logs="recentLogs" compact />
        </section>

        <!-- Қойындылар -->
        <section class="section">
            <nav class="tabs" role="tablist">
                <button class="tab" role="tab" :aria-selected="tab === 'scenes'" :class="{ active: tab === 'scenes' }" @click="tab = 'scenes'">
                    <Icon name="film" :size="16" /> Кадрлар<span class="count">{{ s.scenes.length }}</span>
                </button>
                <button class="tab" role="tab" :aria-selected="tab === 'photos'" :class="{ active: tab === 'photos' }" @click="tab = 'photos'">
                    <Icon name="image" :size="16" /> Фотолар<span class="count">{{ photoCount }}</span>
                </button>
                <button class="tab" role="tab" :aria-selected="tab === 'script'" :class="{ active: tab === 'script' }" @click="tab = 'script'">
                    <Icon name="text" :size="16" /> Сценарий
                </button>
                <button class="tab" role="tab" :aria-selected="tab === 'log'" :class="{ active: tab === 'log' }" @click="tab = 'log'">
                    <Icon name="list" :size="16" /> Журнал<span class="count" :class="{ warn: problemCount }">{{ s.logs.length }}</span>
                </button>
            </nav>

            <!-- Кадрлар -->
            <div v-if="tab === 'scenes'" class="stack-lg">
                <div v-if="!s.scenes.length" class="empty card">
                    <Icon name="film" :size="30" />
                    <p>{{ running ? 'Сценарист кадрларды дайындап жатыр…' : 'Кадрлар сценарист жұмысынан кейін пайда болады.' }}</p>
                </div>
                <SceneCard v-for="scene in s.scenes" :key="scene.id" :scene="scene" :aspect="p.aspect_ratio"
                           :active-task="sceneTask(scene)" @regenerate="regenScene" />
            </div>

            <!-- Фотолар -->
            <div v-else-if="tab === 'photos'" class="stack-lg">
                <section class="card">
                    <div class="section-head">
                        <h2>Жүктелген фотолар</h2>
                        <span class="small faint">Түпнұсқа және Фото-агент жақсартқан нұсқа</span>
                    </div>
                    <div class="pairs">
                        <div v-for="(o, i) in s.originals" :key="o.id" class="pair">
                            <PhotoTile :photo="o" :title="`Түпнұсқа #${i + 1}`" />
                            <span class="pair-arrow"><Icon name="arrowRight" :size="18" /></span>
                            <PhotoTile v-for="e in enhancedOf(o)" :key="e.id" :photo="e" :title="`Жақсартылған #${i + 1}`"
                                       :working="photoWorking(e)" @regenerate="regenPhoto" />
                            <div v-if="!enhancedOf(o).length" class="tile tile-empty">
                                <Icon name="sparkles" :size="22" />
                                <span class="small">Сценаристен кейін жақсартылады</span>
                            </div>
                        </div>
                    </div>
                </section>

                <section v-for="c in s.characters" :key="c.id" class="card character">
                    <div class="character-info">
                        <h2>{{ c.name }}</h2>
                        <p v-if="c.description">{{ c.description }}</p>
                        <details v-if="c.appearance" class="history">
                            <summary>Сыртқы келбеті (агенттерге арналған сипаттама)</summary>
                            <p class="small muted mono pre">{{ c.appearance }}</p>
                        </details>
                        <p class="small faint">Түпнұсқа фотолар: {{ c.photo_ids.map((id) => '#' + originalIndex(id)).join(', ') || 'жоқ' }}</p>
                    </div>
                    <div class="angles">
                        <PhotoTile v-for="a in c.angles" :key="a.id" :photo="a" :title="a.angle_label + ' ракурс'"
                                   :working="photoWorking(a)" @regenerate="regenPhoto" />
                        <p v-if="!c.angles.length" class="small faint">Бұл кейіпкерге фото тағайындалмаған, сондықтан ракурс жасалмайды.</p>
                    </div>
                </section>
                <div v-if="!s.characters.length" class="empty card">
                    <Icon name="users" :size="30" />
                    <p>Кейіпкерлер сценарист жұмысынан кейін пайда болады.</p>
                </div>
            </div>

            <!-- Сценарий -->
            <div v-else-if="tab === 'script'" class="script-grid">
                <section class="card">
                    <div class="section-head"><h2>Сіздің сценарийіңіз</h2></div>
                    <p class="pre">{{ p.script }}</p>
                </section>
                <section class="card">
                    <div class="section-head"><h2>Толықтырылған сценарий</h2></div>
                    <p v-if="p.style" class="small muted">Стиль: <span class="mono">{{ p.style }}</span></p>
                    <p v-if="p.expanded_script" class="pre">{{ p.expanded_script }}</p>
                    <p v-else class="faint">{{ running ? 'Сценарист жұмыс істеп жатыр…' : 'Сценарист әлі жұмыс істеген жоқ.' }}</p>
                </section>
            </div>

            <!-- Журнал -->
            <div v-else class="card log-card">
                <div class="log-filters">
                    <button class="chip-btn" :class="{ on: !logFilter }" @click="logFilter = null">Барлығы</button>
                    <button v-for="(name, key) in agentNames" :key="key" class="chip-btn" :class="{ on: logFilter === key }"
                            @click="logFilter = logFilter === key ? null : key">
                        <Icon :name="agentIcons[key]" :size="13" /> {{ name }}
                    </button>
                    <label class="switch">
                        <input v-model="problemsOnly" type="checkbox" />
                        <span>Тек ескерту мен қате<template v-if="problemCount"> ({{ problemCount }})</template></span>
                    </label>
                </div>
                <div ref="logBox" class="log-scroll">
                    <LogList :logs="filteredLogs" />
                    <p v-if="!filteredLogs.length" class="faint empty-line">Жазба жоқ.</p>
                </div>
            </div>
        </section>
    </main>

    <!-- Қайта жасау диалогы -->
    <Transition name="fade">
        <div v-if="dialog" class="overlay" @click.self="dialog = null">
            <form class="dialog" @submit.prevent="confirmDialog">
                <div class="dialog-head">
                    <h2 v-if="dialog.kind === 'scene'">Кадр {{ dialog.target.number }}: қайта жасау</h2>
                    <h2 v-else>Суретті қайта жасау</h2>
                    <button type="button" class="btn sm ghost icon-only" aria-label="Жабу" @click="dialog = null"><Icon name="x" /></button>
                </div>
                <div v-if="dialog.kind === 'scene'" class="mode-list">
                    <label v-for="m in modes" :key="m.key" class="mode"
                           :class="{ on: dialog.mode === m.key, disabled: m.needsPrompt && !dialog.target.prompt }">
                        <input v-model="dialog.mode" type="radio" :value="m.key" :disabled="m.needsPrompt && !dialog.target.prompt" />
                        <span class="mode-icon"><Icon :name="m.icon" :size="18" /></span>
                        <span class="mode-text"><b>{{ m.title }}</b><span class="small muted">{{ m.text }}</span></span>
                    </label>
                </div>
                <label class="field">
                    <span>Ескерту <span class="faint">(міндетті емес)</span></span>
                    <span class="hint">Не өзгеруі керек? Мысалы: «камера баяу жақындасын», «кейіпкер күлімдесін». Агенттер осыны ескереді.</span>
                    <textarea v-model="dialog.note" rows="4" maxlength="2000"></textarea>
                </label>
                <div class="dialog-actions">
                    <button type="button" class="btn ghost" @click="dialog = null">Болдырмау</button>
                    <button type="submit" class="btn primary"><Icon name="refresh" :size="16" /> Қайта жасау</button>
                </div>
            </form>
        </div>
    </Transition>

    <Overlays />
</template>
