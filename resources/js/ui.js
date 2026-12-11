// Ортақ мәтіндер мен көмекші функциялар.
export const projectStatus = {
    draft: { label: 'Жоба', tone: 'muted' },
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
    ready: { label: 'Видео кезегінде', tone: 'muted' },
    video_generated: { label: 'Видео тексерілуде', tone: 'work' },
    done: { label: 'Дайын', tone: 'ok' },
    warning: { label: 'Ескертумен дайын', tone: 'warn' },
};

export const agentIcons = {
    screenwriter: '✍️',
    photo: '📸',
    photo_review: '🔍',
    prompt: '📝',
    prompt_review: '✅',
    video: '🎬',
    video_review: '👁️',
    system: '⚙️',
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
