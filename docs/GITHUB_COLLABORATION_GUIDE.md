# GitHub Repository & Team Collaboration Guide (دليل الرفع والمشاركة على GitHub)

This guide explains how to upload the sanitized **`nis-platform-github/`** folder to GitHub, invite your graduation project partner cleanly without exposing production passwords, and run the project locally via **Docker** or **XAMPP**.

---

## 1. Why `nis-platform-github/` Is Separate from Your Live Hosting Folder

| Folder | Purpose | Config Credentials |
| :--- | :--- | :--- |
| **`nis-platform/`** | Your live upload folder (InfinityFree / Azure VM) | Keeps live DB config & Recovery constants ready |
| **`nis-platform-github/`** | Safe clean Git repository for GitHub & teammates | Uses safe localhost defaults + git-ignored `config/config.local.php` (zero live passwords leaked!) |

---

## 2. Push `nis-platform-github` to GitHub (First Time Setup)

Open PowerShell / Terminal inside `nis-platform-github`:

```bash
cd "C:\Users\user\.gemini\antigravity\scratch\nis-platform-github"
git init -b main
git status
# Make sure config/config.local.php and uploads/files/* are NOT listed (ignored by .gitignore)
git add .
git commit -m "V7.0: NIS Learning Platform + 3FA Recovery Vault + Interactive Mind Maps"
```

Create a **Private** repository on GitHub (recommended for your graduation project before defense!), e.g., `nis-learning-platform`, then push:

```bash
git remote add origin https://github.com/<YOUR-USERNAME>/nis-learning-platform.git
git push -u origin main
```

---

## 3. How to Give Your Partner Allowance (Permissions) to Work on Files

### Step A — Invite Your Partner as a Collaborator (Write Access)
1. Open your GitHub repository -> **Settings** (top tab).
2. In the left sidebar, click **Collaborators** (or **Collaborators and teams**).
3. Click **Add people** (green button).
4. Enter your partner's **GitHub username or email address**.
5. Select **Write** access (in personal repos, Collaborators get **Push/Write** permission automatically; in an Organization repo choose **Write**, NOT **Admin**, so only you control repository deletion and secrets!).
6. Ask your partner to open their email and click **Accept invitation**.

### Step B — Protect Your `main` Branch So Nobody Breaks Live Code
1. On GitHub, go to **Settings -> Branches -> Add branch ruleset** (or **Add classic branch protection rule**).
2. Branch name pattern: `main`
3. Enable:
   - **Require a pull request before merging** (so your partner pushes to a feature branch like `feature/quiz-ui` and you review/approve before it enters `main`).
   - Optionally check **Do not allow bypassing the above settings**.

### Step C — Daily Workflow for Your Partner
```bash
git clone https://github.com/<YOUR-USERNAME>/nis-learning-platform.git
cd nis-learning-platform
git checkout -b partner-updates
# Edit code cleanly...
git add .
git commit -m "Describe what was updated"
git push -u origin partner-updates
# Then open a Pull Request on GitHub to merge into main!
```

---

## 4. How Your Partner Runs the Project Locally in 2 Minutes

### Option A — One-Command Docker (Fastest, Works Identically on Windows/macOS/Linux)
```bash
docker compose up -d --build
```
- Platform opens at **`http://localhost:8080/`**
- MySQL 8.4 initializes all **27 tables** from `sql/schema.sql` automatically!
- CEO Portal: `http://localhost:8080/gate.php?portal=ceo-hq-901` (`ceo` / `CEO-NIS-2026`)
- 3FA Recovery Vault: `http://localhost:8080/gate.php?portal=ceo-recovery-nis-9921` (`ceo` / `CEO-NIS-2026` / PIN `901921`)

### Option B — XAMPP / Laragon (Traditional Local PHP + MySQL)
1. Copy `nis-platform-github` into `C:\xampp\htdocs\nis-platform`.
2. Copy `config/config.local.example.php` -> **`config/config.local.php`** and set your local MySQL credentials (`127.0.0.1`, `nis_platform`, `root`, `""`).
3. Create database `nis_platform` in phpMyAdmin and import `sql/schema.sql` (or visit `index.php` once for auto-install).
4. Visit `http://localhost/nis-platform/` and open `docs/mindmap/index.html` to explore the full architecture!
