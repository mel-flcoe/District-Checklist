# District Checklist — introduction for the district team

**Site:** https://checklist.flcoe.org

District Checklist is the district’s shared place to assign, track, and complete school and staff checklist tasks. People sign in with their Microsoft 365 account. The app is the system of record for users, schools, roles, and task completion.

## Standing requirements

- **Mobile-friendly and responsive** — The web UI must work on common phone widths without horizontal page scroll: task screens, article/digest-related pages, admin screens, and digest emails (Outlook and mobile HTML). Prefer fluid layouts, touch-friendly controls, and tables that stack or scroll. Project Agent Store preferences (for example `preferences.md`) are coordinator context only; **in-repo docs in this repository are the source of truth for PRs and implementation.**

## Overview

Use District Checklist when the district needs a clear, dated list of work that schools or individuals must finish. Tasks can belong to a school (one completion clears it for the school) or to a person (each assignee completes their own). Recurring monthly and yearly items follow a fixed calendar.

District Admins manage schools, users, roles, assignments, branding, and the daily email. District View can open the same admin screens to review status but cannot change data. School managers can focus school lists on the schools they manage. A SharePoint smart object can show a signed-in user’s own tasks inside SharePoint.

## Key features

- **Microsoft 365 sign-in** — Users sign in with Entra ID. The app matches people by email and can refresh name and job title from Microsoft on login.
- **My tasks** — Each person sees open checklist items assigned to their roles, with due dates and complete actions.
- **School or individual completion** — School-mode tasks clear for the whole school; individual-mode tasks clear only for that person.
- **School status** — Roles with school status access can see open work at their school, including items assigned to other roles.
- **Admin dashboard** — District Admin and District View land on a dashboard of school tiles for tasks due within seven days and past due.
- **Schools, users, roles, and assignments** — Maintain schools (optional manager), users, roles, and who holds which role at which school. Inactive rows can be hidden by default.
- **District and school tasks** — Create and assign district-wide or school-scoped tasks, with CSV import where supported.
- **Daily HTML reminder email** — Once a day, school staff with qualifying assigned work get one email for tasks past due or due within seven days. Past-due lines show a warning icon and a red due date. Users with an active school-scoped role that can view school status also see other open tasks at their assigned school(s). District View and District Admin do not receive daily digests from district-wide visibility. A District Manager receives a daily digest only when they manage at least one school. Managing a school does not add school-status lines to that digest; past-due emails CC the school manager when one is set, and only when the notice includes a past-due item. Subject uses school code(s) and the person’s display name. Admins edit the intro and send time on Settings.
- **Settings and branding** — Organization name, logo and favicon upload, digest intro (HTML editor), and digest send time and time zone.
- **Print and review** — School view and print pages list open past-due and upcoming tasks by due date, with the same past-due styling.
- **SharePoint embed** — An SPFx web part can call the app API to show the signed-in user’s tasks in SharePoint.

## Who uses what

| Role | What they do |
| --- | --- |
| All signed-in users | My tasks; complete assigned work |
| School status roles | School status views; digest may include other school tasks at assigned schools |
| School managers | Optionally filter school lists to schools they manage; CC on past-due digests only |
| District Manager | Day-to-day admin; daily digest only when they manage at least one school |
| District View | Read-only admin screens and dashboard; no daily digest from district visibility |
| District Admin | Full admin: schools, users, roles, assignments, settings, imports; no daily digest from district visibility |

## Getting started

1. Open https://checklist.flcoe.org and sign in with your district Microsoft account.
2. District Admins: confirm your user is marked District Admin, set organization branding and digest schedule on **Settings**, then review schools and assignments.
3. Everyone else: start from **My tasks** (or the SharePoint task web part when it is installed).

Dates in the app and emails use the format **MMM DD, YYYY** (for example, Dec 17, 2026).
