# ExamKit – Portable Study Portal & AI Exam Simulator

A lightweight, portable, zero-database PHP web application for preparing for any exam, test, or oral defense. Includes 3D flashcards, active-recall quizzes, topic overviews with direct `#page=X` PDF previews, glossaries, a dedicated multimedia gallery (`content/`), material downloads (with ZIP export), switchable UI themes, Dark/Light mode, accent color customization, and an AI oral exam simulator powered by Google Gemini.

---

## 1. Requirements
- **PHP 8.0+** with `curl` (Gemini API) and `zip` (ZIP export) extensions enabled.
- Any web server (Apache, Nginx, shared hosting, or local `php -S localhost:8000`).
- **No database required** – everything runs on JSON files and PHP sessions.

---

## 2. Folder Structure

```text
/your-project/
├── index.php                  # Subject hub & AI simulator entry
├── predmet.php                # Study workspace (flashcards, quiz, overview, glossary, media, materials)
├── simulace.php               # AI oral exam simulator (chat, timer, side-panel iframe help, dictation)
├── hodnoceni.php              # Gemini API backend (rubric-driven Socratic questioning)
├── config_loader.php          # Config loader, auto-discovery & shared settings UI
├── theme.js                   # Theme, Dark/Light switch & accent color manager (localStorage synced)
├── themes/
│   ├── academic.css           # Clean academic/documentation theme (zero animations)
│   ├── editorial.css          # Warm borderless editorial theme (subtle animations)
│   └── retro2005.css          # Authentic 2005 web theme (780px box, Verdana, IRC chat)
├── config.json                # Public configuration (title, default theme, accent color, subjects)
├── api_config.example.php     # Template for API key (rename to api_config.php)
├── api_config.php             # Secret Gemini API key (ignored by .gitignore)
├── .gitignore                 # Prevents committing api_config.php
└── ukazkovy_predmet/          # Any subject folder (folder name = subject ID)
    ├── data.json              # Subject content (flashcards, quiz, overview, glossary, oral_exam)
    ├── content/               # Multimedia files (.mp4, .webm, .mp3, .m4a, .wav, .png, .jpg, .svg)
    └── materialy/             # Study PDFs & attachments (ZIP download + #page=X previews)
```

---

## 3. Quick Setup

1. **Add your Gemini API key:** Open `api_config.php` (or copy `api_config.example.php` to `api_config.php`) and set your key from [Google AI Studio](https://aistudio.google.com/):
   ```php
   define('GEMINI_API_KEY', 'YOUR_ACTUAL_API_KEY');
   ```
2. **Customize `config.json`:** Set `app_title`, `exam_context` (passed to the AI examiner), `default_style` (`"academic"`, `"editorial"`, or `"retro2005"`), `accent_color`, and your `groups`/`subjects`.
   - Leave `"groups": []` to **auto-discover** all subfolders containing `data.json`.
   - In **single-subject mode** (only 1 subject present), *Random Simulation* automatically draws up to `max_topics` distinct topics from that subject.
3. **Add subjects & files:**
   - Create a subfolder (e.g. `biology_1/`).
   - Put `data.json` inside it.
   - Put PDFs/notes into `biology_1/materialy/` (referenced in `overview` via `"reference_file": "slides.pdf#page=12"`).
   - Put videos, audio recordings, or diagrams into `biology_1/content/` – they appear automatically in the **Média** tab.

---

## 4. UI Customization (Gear Menu)
Every page features a gear icon pinned to the right edge of the header with:
- **Theme selector:** Switch between *Akademický*, *Editoriální*, and *Rok 2005*.
- **Dark Mode toggle switch:** Smooth toggle synced across browser tabs and the simulator's side-panel `<iframe>`.
- **Accent color picker:** 5 curated presets, a custom color picker, and a *Reset* button back to `config.json`.

All user preferences are stored locally in `localStorage` so users never overwrite each other's settings.

---

## 5. License
MIT License.
