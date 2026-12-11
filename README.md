# AI Видео Студия — көп агентті конвейер

Laravel 12 + Inertia 2 + Vue 3. Интерфейс қазақша. Сценарий мен 1–10 фотодан кадр-кадрымен видео жасайды. Монтаж жоқ, ElevenLabs жоқ, шығын есептелмейді.

## Агенттер
| # | Агент | Не істейді | Модель (.env) |
|---|-------|-----------|---------------|
| 1 | Сценарист | Сценарийді толықтырып, кадрларға бөледі, кейіпкерлерді фотолармен байланыстырады | `GEMINI_TEXT_MODEL` |
| 2 | Фото-агент | Әр фотоның сапасын көтереді, әр кейіпкерге алды/жаны/арты ракурстарын жасайды | `GEMINI_IMAGE_MODEL` (Nano Banana) |
| 3 | Фото-тексеруші | Түпнұсқамен салыстырады, ұқсамаса түзету нұсқауымен қайта жасатады (`STUDIO_PHOTO_MAX_ATTEMPTS`) | `GEMINI_TEXT_MODEL` |
| 4 | Промпт-жазушы | Әр кадрға ағылшынша видео промпт пен бастапқы кадр суретін жасайды | text + image |
| 5 | Промпт-тексеруші | Промптты түзетеді, бастапқы кадрды тексереді (қажет болса қайта жасатады) | `GEMINI_TEXT_MODEL` |
| 6 | Видео-агент | Бастапқы кадр + кейіпкер референстері + промпт → видео | `GEMINI_VIDEO_MODEL` (Gemini Omni Flash, `/v1beta/interactions`) |
| 7 | Видео-тексеруші | Видеоны Gemini арқылы қарайды, қате болса нұсқаумен қайта жасатады (`STUDIO_VIDEO_MAX_ATTEMPTS`) | `GEMINI_REVIEW_MODEL` |

Барлық сұраныс Gemini Interactions API арқылы жүреді (`POST /v1beta/interactions`, `Api-Revision: 2026-05-20`, `app/Studio/Ai/GeminiClient.php`).

Модель атаулары мен сұраныс пішімі ресми `google-genai` SDK (Interactions типтері) мен Google cookbook-тағы `Get_started_Omni` нұсқаулығы бойынша тексерілді:
- мәтін: `gemini-3.8-flash`; агенттер JSON қайтарады, сондықтан `response_format: {type: text, mime_type: application/json}` қолданылады;
- сурет (Nano Banana): `gemini-3.1-flash-image`; `response_format: {type: image, aspect_ratio, image_size: 512|1K|2K|4K}`;
- видео (Gemini Omni Flash): `gemini-omni-1.2-flash` (тек `v1beta`). `response_format: {type: video, aspect_ratio: 16:9|9:16, resolution: 360p|720p|1080p|4k, duration: "3s"…"15s", delivery: uri|inline}`. Бір сұраныста ең көбі 6 референс сурет жіберуге болады. Видео `background: true` режимінде жасалады, нәтиже `GET /v1beta/interactions/{id}` арқылы күтіледі, ал файл `GET /v1beta/files/{id}:download?alt=media` арқылы жүктеледі. Модель background режимін қабылдамаса, сұраныс синхронды түрде қайталанады.

## Орнату және іске қосу (Windows / OSPanel)
1. `setup.bat`: PHP 8.2+ (OSPanel PHP_8.3) табады, сосын composer install, .env, APP_KEY, Gemini кілтін сұрау, SQLite migrate, npm install және npm run build жасайды.
   Кілтті бос қалдырсаңыз, **демо-режим** (`STUDIO_FAKE_AI=true`) қосылады: API-сіз жалған суреттер мен видео жасалады.
2. `start.bat`: үзілген жұмыстарды қалпына келтіреді (`php artisan studio:recover`), **Queue worker** мен **Server** терезелерін ашады, браузерде http://127.0.0.1:8000 бетін ашады. Басқа порт керек болса: `start.bat 8080`.

Нақты режимге көшу: `.env` ішінде `GEMINI_API_KEY=...` және `STUDIO_FAKE_AI=false` деп жазып, start.bat-ты қайта іске қосыңыз.

## Үзілгеннен жалғастыру
- Конвейер бір-бір «жұмыс бірлігімен» жүреді (бір фото, бір кадр). Әр нәтиже бірден ДҚ-ға жазылады.
- API қатесі болса, қадам 3 ретке дейін кідіріспен қайталанады. Одан кейін жоба «Қате» күйіне өтеді. «Жалғастыру» батырмасы жұмысты тоқтаған жерінен бастайды.
- Worker немесе компьютер өшіп қалса, `start.bat` ілініп қалған тапсырмаларды тазалап, жұмысты жалғастырады.

## Тесттер
```
composer install
php vendor/bin/phpunit
```
Тесттер демо-клиентпен бүкіл тізбекті (7 агент, қайта жасату циклдері, қате/жалғастыру, құлып) және Gemini сұраныстарының пішімін (`Http::fake`) тексереді.

## Құрылым
- `app/Studio/Pipeline.php`: кезең реті және келесі жұмысты таңдау
- `app/Studio/Agents/*`: 7 агент (промпттар осында)
- `app/Jobs/AdvanceProject.php`: queue қадамы
- `resources/js/Pages/Projects/*`: UI (2,5 секунд сайын тірідей жаңарады)
- Файлдар: `storage/app/private/projects/{id}/`

## Ескертулер
- OSPanel-дегі PHP 8.3-те CA сертификаттары қосылмаған, сондықтан жоба `storage/cacert.pem` файлын қолданады (setup.bat оны көшіреді).
- Gemini API нақты кілтпен тексерілмеген (кілт берілмеді). Сұраныс пішімі ресми google-genai SDK типтері бойынша жазылып, тесттермен тексерілді.
- `node_modules` Windows үшін орнатылған. Linux/macOS-та алдымен `npm ci`, содан кейін `npm run build` іске қосыңыз.
