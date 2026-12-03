# University Complaints Management System — V1 Plan

## 1. Goal

Build a very simple complaint management system that students and college staff will actually use. V1 should focus on submitting, assigning, tracking, escalating, resolving, and reviewing complaints.

**Guiding rule:** Do not add features until the existing workflow is working and being used.

## 2. User roles

Use one authentication system with role-based access control (RBAC). After login, users are directed to the dashboard for their role.

### Login method and student eligibility
- Use **Google Sign-In** for users.
- Accept only Google accounts whose email address ends with `@rguktsklm.ac.in`.
- Reject sign-ins from other email domains.
- Apply the domain check on the backend as well as the frontend; do not rely only on the email shown by the browser.
- Use the verified Google email as the user's login identity.
- For students, capture and validate their college roll number during first-time registration.

### Student roll number format
- Student roll numbers begin with `SXXYYYY`.
- `XX` represents the year the student joined the university. For example, `22` means the 2022 batch.
- `YYYY` represents the student's individual number/sequence, following the college's official roll-number convention.
- Validate the roll number format and prevent duplicate roll numbers.
- Do not calculate a student's current year of study from the roll number alone. If needed, derive it from the joining year and the current academic year, accounting for the college's academic calendar.

Example: a student from the 2022 batch is in the third year during 2026, assuming the 2026 academic year has progressed to that cohort's third year.

| Role | Responsibilities |
|---|---|
| Student | Register, log in, submit complaints using their identity, track complaints, receive email updates, and submit feedback |
| Department Coordinator | View complaints assigned to their department, update status, resolve complaints, or escalate with a reason |
| College Management | Monitor all complaints, handle escalated complaints, resolve them, or return them to coordinators with a reason |
| IT Admin | Manage users, departments, and coordinator assignments |

## 3. Departments

V1 includes these six departments:

1. Plumbing
2. Water
3. Electrical
4. Student Welfare
5. Academics
6. College Administration

For V1, each department has one designated primary coordinator. IT Admin can change the coordinator when needed.

## 4. Core V1 features

### 4.1 Student module
- Student registration and login.
- Submit an identity-based complaint.
- Select a department.
- Enter complaint title and description.
- Receive a unique complaint token.
- View complaint status and resolution remarks.
- Receive email notifications for important updates.
- Submit feedback after resolution.

**Anonymous complaints are not supported in V1.**

### 4.2 Coordinator module
- View complaints automatically assigned to their department.
- Open and review complaint details.
- Update complaint status.
- Resolve a complaint with resolution remarks.
- Escalate a complaint to College Management with a mandatory reason.

### 4.3 College Management module
- View all complaints.
- View escalated complaints.
- Review complaint details and escalation reasons.
- Resolve complaints with resolution remarks.
- Return complaints to the coordinator with a mandatory reason.
- Monitor basic complaint counts and statuses.

### 4.4 IT Admin module
- Create and manage student accounts.
- Create and manage coordinator accounts.
- Create and manage College Management accounts.
- Create, edit, and deactivate departments.
- Assign or change each department's primary coordinator.

### 4.5 Email notifications
Send emails only for important events:

| Event | Recipient |
|---|---|
| Complaint submitted | Student |
| New complaint assigned | Department Coordinator |
| Complaint escalated | College Management |
| Complaint returned | Department Coordinator |
| Complaint resolved | Student |
| Complaint status updated | Student |

Avoid newsletters, unnecessary reminders, and complex notification rules in V1.

### 4.6 Student feedback
- Show feedback option after a complaint is resolved.
- Student can give a rating from 1 to 5.
- Optional written comment.
- One feedback submission per complaint.
- College Management can view feedback.

## 5. Complaint workflow

1. Student logs in and submits a complaint.
2. Student selects one of the six departments.
3. System generates a unique complaint token.
4. System automatically assigns the complaint to that department's primary coordinator.
5. Coordinator reviews the complaint.
6. Coordinator either:
   - Resolves it and enters resolution remarks; or
   - Escalates it to College Management and provides a reason.
7. College Management either:
   - Resolves it and enters resolution remarks; or
   - Returns it to the coordinator with a reason.
8. Student can track the complaint throughout the process.
9. Once resolved, the student receives an email and can submit feedback.

## 6. Simple complaint statuses

Use a small, clear status set:

| Status | Meaning |
|---|---|
| SUBMITTED | Complaint has been submitted |
| IN_PROGRESS | Coordinator or management is working on it |
| ESCALATED | Complaint has been sent to College Management |
| RETURNED | Management has returned it to the coordinator |
| RESOLVED | A resolution has been recorded |

Keep the current complaint status separate from its assigned owner. Record ownership and status changes in the complaint history.

## 7. Essential screens

| Role | Screens |
|---|---|
| Student | Dashboard, Raise Complaint, My Complaints, Complaint Details, Feedback |
| Coordinator | Dashboard, Department Complaints, Complaint Details |
| College Management | Dashboard, All Complaints, Escalated Complaints, Complaint Details, Basic Reports |
| IT Admin | Dashboard, Manage Students, Manage Coordinators, Manage Departments, Manage Users |

## 8. Simple database structure

Start with six tables:

| Table | Purpose |
|---|---|
| `users` | All students, coordinators, management users, and IT admins; role identifies access |
| `departments` | The six departments |
| `complaints` | Complaint title, description, token, department, current status, and current owner |
| `complaint_history` | Status changes, assignment changes, escalation reasons, return reasons, and resolution remarks |
| `feedback` | Student rating and optional comment |
| `notifications` | Email notification records and delivery status |

Suggested complaint fields include:
- `id`
- `token`
- `student_id`
- `department_id`
- `assigned_to`
- `title`
- `description`
- `status`
- `created_at`
- `updated_at`
- `resolved_at`

Use foreign keys for relationships. Keep a history record whenever the status or owner changes.

## 9. Technology stack and hosting

| Layer | Technology |
|---|---|
| Frontend | PHP-rendered pages with HTML, CSS, JavaScript, and Bootstrap (keep the UI simple) |
| Backend | PHP |
| Database | MySQL |
| Authentication | Google Sign-In / Google Identity Services |
| Email notifications | PHP mailer library with SMTP |
| Hosting | Hostinger |

Deploy the PHP application and MySQL database on Hostinger. Use one application and one database. Do not use microservices, Redis, message queues, or separate frontend/backend hosting for V1.

### Google Sign-In implementation notes
- Configure Google OAuth credentials for the production domain.
- Verify the Google ID token on the PHP backend.
- Check that the email is verified and its domain is exactly `rguktsklm.ac.in`.
- Create or retrieve the local user account after successful verification.
- Assign permissions using the local user role; Google login must not let users choose or grant themselves privileged roles.
- IT Admin should create or approve coordinator and management accounts and assign their roles.

## 10. Development order

Build and test in this order:

1. **Authentication:** Registration, login, roles, and role-based dashboards.
2. **Student complaints:** Submit complaint, generate token, and track status.
3. **Coordinator workflow:** Automatic department assignment, status updates, and resolution.
4. **Management workflow:** View all complaints, escalation, resolution, and return with reasons.
5. **Email notifications:** Add the six important email events.
6. **Feedback and IT Admin:** Add ratings and user/department management.

## 11. Explicitly out of scope for V1

Do not build these now:

- Chat system
- Real-time notifications
- AI complaint classification
- Complex token transfer workflows
- Advanced analytics
- SLA automation
- Anonymous complaints
- Student satisfaction surveys beyond a simple rating and optional comment
- Mobile application

## 12. V1 completion criteria

V1 is ready for a small college pilot when:

- A student can register and log in.
- A student can submit an identity-based complaint and receive a token.
- The complaint is automatically assigned to the correct department coordinator.
- The coordinator can update, resolve, or escalate the complaint with a reason.
- Management can view all complaints, resolve escalations, or return them with a reason.
- The student can track the complaint and see resolution remarks.
- Required email notifications are sent.
- The student can submit feedback after resolution.
- IT Admin can manage users, departments, and coordinator assignments.
- Users can only access actions and information permitted for their role.

**Final principle:** Deliver one complete, usable complaint submission-to-resolution workflow first. Add improvements only after students and staff have started using V1 and a real need has been observed.
