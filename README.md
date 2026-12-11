Portable Study & AI Exam Simulator

A lightweight, portable PHP web application for preparing for any exam, test, or oral defense—no database required. It includes 3D flashcards, active-recall quizzes, topic overviews with embedded PDF previews, a glossary, a study material repository (with one-click ZIP export), a synced Dark/Light mode (D/L), and an interactive AI oral exam simulator with voice dictation.

1. Server Requirements

PHP 8.0+ with the curl (Gemini API communication) and zip (bulk material download) extensions enabled.

Any web server (Apache, Nginx, shared hosting, or local php -S localhost:8000).

Zero database – everything runs purely on files (JSON + PHP Sessions).

2. Folder Structure

/your-project/
├── index.php                # Subject dashboard & entry point to AI simulation
├── predmet.php              # Study hub (flashcards, quiz, overview, glossary, media, materials)
├── simulace.php             # AI oral exam (chat, timer, side-panel iframe help, voice dictation)
├── hodnoceni.php            # Backend bridge for Gemini API (Socratic questioning)
├── config_loader.php        # Shared config loader & automatic folder discovery
├── style.css                # Styling including Light/Dark mode
├── config.json              # PUBLIC configuration (title, colors, subject list, limits)
├── api_config.php           # SECRET file with your Gemini API key (do not commit to Git!)
└── ukazkovy_predmet/        # Any subject folder (folder name = subject ID)
    ├── data.json            # Subject data (flashcards, quiz, overview, glossary, oral_exam)
    ├── (optional .mp4/.mp3) # Video/audio files are auto-detected
    └── materialy/           # PDF scripts, slides, and images for download & iframe preview


3. Quick Setup (3 Steps)

Step 1: Set Your API Key

Open api_config.php and insert your free API key from Google AI Studio:

define('GEMINI_API_KEY', 'YOUR_ACTUAL_API_KEY');


Security Note: Never place your API key inside config.json, as .json files can be read directly in a browser. Make sure api_config.php is listed in your .gitignore.

Step 2: Customize config.json

Edit the application title, exam context (passed to the AI examiner), accent color, and subject list:

exam_context: E.g., "a written and oral exam in Macroeconomics" or "a final defense in Computer Science".

groups: Organizes subjects into categories/pillars. If you leave "groups": [] empty, the system will automatically detect all subfolders containing a data.json file.

Single-Subject Mode: If you only include one subject folder, the Random Simulation in simulace.php automatically draws up to max_topics (default 3) different topics from that single subject.

Step 3: Add Subjects & Materials

Create a new subfolder (e.g., biology_1 – avoid spaces and special characters).

Inside it, create a materialy/ subfolder and upload your PDF scripts or images.

Generate a data.json file (see the prompt templates below) and save it to biology_1/data.json.

Register the subject in config.json (or leave groups: [] for auto-discovery).

4. Prompt Templates for Generating data.json (e.g., in NotebookLM)

A) Core Study Data (flashcards, glossary, overview, quiz)

From the uploaded sources, generate a clean, valid JSON (awithout Markdown code fences) with 4 top-level keys: flashcards (array of {"q", "a"}), glossary (array of {"term", "definition", "context", "origin"}), overview (array of {"topic", "summary", "reference_file"}), and quiz (array of objects with qvestion, moznost1..moznost4, zdroj_hlavni, subq1, odpoved1sub1..odpoved4sub1, zdroj_sub1, and spravne_odpovedi: array of 1-based indices 1–4).
For reference_file in overview, use exclusively the exact filename of an uploaded PDF source with a page anchor in the format filename.pdf#page=X (never invent .png image filenames).

B) AI Oral Exam Rubric (oral_exam)

Identify 5 core exam topics from the uploaded materials and generate a clean, valid JSON with a single top-level key "oral_exam". Each object in the array must contain:

"topic": Topic title.

"context_and_rubric": Evaluation guidelines for the AI examiner (what to expect for Mild, Standard, and High difficulty).

"key_concepts": Array of 4–6 essential terms the student should cover.

"practical_examples": Array of 1–2 real-world examples.

"typical_questions": Array of 3 Socratic guiding/follow-up questions.

5. Key Features

Dark / Light Mode (D / L): The header toggle automatically syncs across all pages, including the side-panel help iframe.

Voice Dictation: The microphone button in simulace.php uses the browser's Web Speech API (supported in Chrome and Edge; language is configured via language in config.json).

Side-Panel Help & Countdown Timer: Optional toggles available before starting an AI simulation.

Auto-Detected Media: Dropping any .mp4, .webm, .mp3, .m4a, or .wav file directly into a subject folder automatically enables the Media tab.

License

Distributed under the MIT License. See LICENSE for more information.