# AI Видео Студия — көп агентті конвейер

Laravel 12 + Inertia 2 + Vue 3. Интерфейс қазақша. Сценарий мен 1–10 фотодан кадр-кадрымен видео жасайды. Монтаж жоқ, ElevenLabs жоқ, шығын есептелмейді.

## Агенттер
| # | Агент | Не істейді | Модель (.env) |
|---|-------|-----------|---------------|
| 1 | Сценарист | Сценарийді толықтырып, кадрларға бөледі, кейіпкерлерді фотолармен байланыстырады | `OPENAI_TEXT_MODEL` |
| 2 | Фото-агент | Әр фотоның сапасын көтереді, әр кейіпкерге алды/жаны/арты ракурстарын жасайды | `OPENAI_IMAGE_MODEL` (gpt-image) |
| 3 | Фото-тексеруші | Түпнұсқамен салыстырады, ұқсамаса түзету нұсқауымен қайта жасатады (`STUDIO_PHOTO_MAX_ATTEMPTS`) | `OPENAI_TEXT_MODEL` |
| 4 | Промпт-жазушы | Әр кадрға ағылшынша видео промпт пен бастапқы кадр суретін жасайды | `OPENAI_TEXT_MODEL` + `OPENAI_IMAGE_MODEL` |
| 5 | Промпт-тексеруші | Промптты түзетеді, бастапқы кадрды тексереді (қажет болса қайта жасатады) | `OPENAI_TEXT_MODEL` |
| 6 | Видео-агент | Бастапқы кадр + кейіпкер референстері + промпт → видео | `GEMINI_VIDEO_MODEL` (Gemini Omni Flash, `/v1beta/interactions`) |
| 7 | Видео-тексеруші | Видеоны Gemini арқылы қарайды, қате болса нұсқаумен қайта жасатады (`STUDIO_VIDEO_MAX_ATTEMPTS`) | `GEMINI_REVIEW_MODEL` |

Мәтін мен сурет OpenAI арқылы, видео мен видеоны тексеру Gemini арқылы жүреді (`app/Studio/Ai/RoutedClient.php`).
OpenAI Videos API (Sora) 2026 жылғы 24 қыркүйекте жабылды, ал OpenAI модельдері видео қабылдамайды, сондықтан видео бөлігі Gemini-де қалды.
Провайдерді `.env` ішінде ауыстыруға болады: `STUDIO_TEXT_PROVIDER`, `STUDIO_IMAGE_PROVIDER` (`openai` немесе `gemini`).

OpenAI (`app/Studio/Ai/OpenAiClient.php`):
- мәтін: `POST /v1/responses`, `gpt-6.2-sol`, JSON үшін `text.format: {type: json_object}`; суреттер `input_image` (base64 data URL) ретінде жіберіледі;
- сурет: референс суреттер болса `POST /v1/images/edits` (multipart, `image[]`, ең көбі 16), болмаса `POST /v1/images/generations`; `gpt-image-2.6-sunburst`, өлшем кадр пішіміне сай (`16:9` → `1536x864`, `9:16` → `864x1536`).

Gemini (`app/Studio/Ai/GeminiClient.php`, `POST /v1beta/interactions`, `Api-Revision: 2026-05-20`):

Модель атаулары мен сұраныс пішімі ресми `google-genai` SDK (Interactions типтері) мен Google cookbook-тағы `Get_started_Omni` нұсқаулығы бойынша тексерілді:
- мәтін: `gemini-3.8-flash`; агенттер JSON қайтарады, сондықтан `response_format: {type: text, mime_type: application/json}` қолданылады;
- сурет (Nano Banana): `gemini-3.1-flash-image`; `response_format: {type: image, aspect_ratio, image_size: 512|1K|2K|4K}`;
- видео (Gemini Omni Flash): `gemini-omni-1.2-flash` (тек `v1beta`). `response_format: {type: video, aspect_ratio: 16:9|9:16, resolution: 360p|720p|1080p|4k, duration: "3s"…"15s", delivery: uri|inline}`. Бір сұраныста ең көбі 6 референс сурет жіберуге болады. Видео `background: true` режимінде жасалады, нәтиже `GET /v1beta/interactions/{id}` арқылы күтіледі, ал файл `GET /v1beta/files/{id}:download?alt=media` арқылы жүктеледі. Модель background режимін қабылдамаса, сұраныс синхронды түрде қайталанады.

## Орнату және іске қосу (Windows / OSPanel)
1. `setup.bat`: PHP 8.2+ (OSPanel PHP_8.3) табады, сосын composer install, .env, APP_KEY, OpenAI және Gemini кілттерін сұрау, SQLite migrate, npm install және npm run build жасайды.
   OpenAI кілтін бос қалдырсаңыз, **демо-режим** (`STUDIO_FAKE_AI=true`) қосылады: API-сіз жалған суреттер мен видео жасалады.
2. `start.bat`: үзілген жұмыстарды қалпына келтіреді (`php artisan studio:recover`), **Queue worker** мен **Server** терезелерін ашады, браузерде http://127.0.0.1:8000 бетін ашады. Басқа порт керек болса: `start.bat 8080`.

Нақты режимге көшу: `.env` ішінде `OPENAI_API_KEY=...`, `GEMINI_API_KEY=...` (видео үшін) және `STUDIO_FAKE_AI=false` деп жазып, start.bat-ты қайта іске қосыңыз.

## Үзілгеннен жалғастыру
- Конвейер бір-бір «жұмыс бірлігімен» жүреді (бір фото, бір кадр). Әр нәтиже бірден ДҚ-ға жазылады.
- API қатесі болса, қадам 3 ретке дейін кідіріспен қайталанады. Одан кейін жоба «Қате» күйіне өтеді. «Жалғастыру» батырмасы жұмысты тоқтаған жерінен бастайды.
- Worker немесе компьютер өшіп қалса, `start.bat` ілініп қалған тапсырмаларды тазалап, жұмысты жалғастырады.

## Тесттер
```
composer install
php vendor/bin/phpunit
```
Тесттер демо-клиентпен бүкіл тізбекті (7 агент, қайта жасату циклдері, қате/жалғастыру, құлып) және OpenAI мен Gemini сұраныстарының пішімін (`Http::fake`) тексереді.

## Құрылым
- `app/Studio/Pipeline.php`: кезең реті және келесі жұмысты таңдау
- `app/Studio/Agents/*`: 7 агент (промпттар осында)
- `app/Jobs/AdvanceProject.php`: queue қадамы
- `resources/js/Pages/Projects/*`: UI (2,5 секунд сайын тірідей жаңарады)
- Файлдар: `storage/app/private/projects/{id}/`

## Ескертулер
- OSPanel-дегі PHP 8.3-те CA сертификаттары қосылмаған, сондықтан жоба `storage/cacert.pem` файлын қолданады (setup.bat оны көшіреді).
- OpenAI және Gemini API нақты кілтпен тексерілмеген (кілт берілмеді). Сұраныс пішімі ресми құжаттама бойынша жазылып, тесттермен тексерілді.
- `node_modules` Windows үшін орнатылған. Linux/macOS-та алдымен `npm ci`, содан кейін `npm run build` іске қосыңыз.
