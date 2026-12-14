import { reactive } from 'vue';

// Ортақ мәтіндер мен көмекші функциялар.
export const projectStatus = {
    draft: { label: 'Іске қосылмаған', tone: 'muted' },
    running: { label: 'Жұмыс істеп жатыр', tone: 'work' },
    paused: { label: 'Тоқтатылған', tone: 'warn' },
    completed: { label: 'Дайын', tone: 'ok' },
    failed: { label: 'Қате', tone: 'bad' },
};

export const agentState = {
    waiting: { label: 'Күтуде', tone: 'muted' },
    working: { label: 'Жұмыста', tone: 'work' },
    done: { label: 'Аяқталды', tone: 'ok' },
    error: { label: 'Қате', tone: 'bad' },
};

export const photoStatus = {
    original: { label: 'Түпнұсқа', tone: 'muted' },
    pending: { label: 'Кезекте', tone: 'muted' },
    generated: { label: 'Тексерілуде', tone: 'work' },
    approved: { label: 'Мақұлданды', tone: 'ok' },
    warning: { label: 'Ескертумен', tone: 'warn' },
    failed: { label: 'Қате', tone: 'bad' },
};

export const sceneStatus = {
    new: { label: 'Промпт күтуде', tone: 'muted' },
    prompted: { label: 'Кадр суреті жасалуда', tone: 'work' },
    framed: { label: 'Промпт тексерілуде', tone: 'work' },
    ready: { label: 'Дайын', tone: 'ok' },
};

// Агенттердің белгішелері (Icon.vue атаулары).
export const agentIcons = {
    screenwriter: 'pen',
    photo: 'camera',
    photo_review: 'search',
    prompt: 'prompt',
    prompt_review: 'shield',
    video: 'video',
    video_review: 'eye',
    system: 'cpu',
};

export const agentNames = {
    screenwriter: 'Сценарист',
    photo: 'Фото-агент',
    photo_review: 'Фото-тексеруші',
    prompt: 'Промпт-жазушы',
    prompt_review: 'Промпт-тексеруші',
    video: 'Видео-агент',
    video_review: 'Видео-тексеруші',
    system: 'Жүйе',
};

// Агент не істейтінін қысқаша түсіндіру (карточкадағы кеңес).
export const agentHints = {
    screenwriter: 'Сценарийді толықтырып, кадрларға бөледі',
    photo: 'Фото сапасын көтеріп, ракурстар жасайды',
    photo_review: 'Суреттерді түпнұсқамен салыстырады',
    prompt: 'Әр кадрға промпт пен бастапқы сурет жасайды',
    prompt_review: 'Промптты түзетіп, кадрды тексереді',
};

/** OpenAI шығыны: «$1.23 · ≈615 ₸» және токендер туралы толық мәлімет (title үшін). */
const num = (n) => Number(n || 0).toLocaleString('ru-RU');
export const money = (u) => (u ? `≈${num(u.kzt)} ₸ · $${Number(u.usd || 0).toFixed(2)}` : '');
export const moneyTitle = (u) => (u && !u.tokens && u.usd
    ? 'OpenAI Usage беті бойынша қолмен енгізілген сома (токендер жазылмаған)'
    : u
    ? `OpenAI шығыны (шамамен, .env-тегі бағамен)\n${num(u.calls)} сұраныс, оның ${num(u.images)} сурет\n`
      + `Токен: ${num(u.tokens)} (кіріс ${num(u.input_tokens)}, шығыс ${num(u.output_tokens)})`
    : '');

export const scoreTone = (s) => (s >= 80 ? 'tone-ok' : s >= 70 ? 'tone-warn' : 'tone-bad');

// ---------------------------------------------------------------- қысқа хабарламалар (toast)
export const toasts = reactive([]);
let toastId = 0;
export function toast(message, tone = 'ok', ms = 3200) {
    const id = ++toastId;
    toasts.push({ id, message, tone });
    setTimeout(() => {
        const i = toasts.findIndex((t) => t.id === id);
        if (i !== -1) toasts.splice(i, 1);
    }, ms);
}
