# 🚆 KTM GO — Rail Ticket Booking & Gamification System

**KTM GO** is a web-based railway ticket booking and passenger engagement platform built with **PHP**, **MySQL**, **HTML**, **CSS**, and **JavaScript**. It streamlines train reservations while rewarding users through an integrated points, badges, and voucher gamification system.

---

## Key Features

### 1. Account Management & Security
- User registration, login, and role-based access control (`users`).
- Audit trail logging for critical actions, system events, and IP addresses (`activity_logs`).

### 2. Rail Operations & Ticketing
- Train, station, and schedule management (`trains`, `stations`, `schedules`).
- Multi-passenger ticket booking with individual seat assignments (`bookings`, `booking_passengers`).
- Payment tracking, payment methods, and refund status management (`payments`).

### 3. Gamification & Community
- Transparent **RailPoints** ledger tracking earned and redeemed points (`railpoints`).
- Rewards catalog and unique redeemable user vouchers (`rewards`, `user_vouchers`).
- Achievement milestones and badges (`user_badges`).
- Lost & Found reporting linked to user accounts and bookings (`lost_found_items`).

---

## Tech Stack

- **Frontend:** HTML5, CSS3, JavaScript
- **Backend:** PHP
- **Database:** MySQL (13 normalized relational tables with `1:M` foreign key constraints)
- **Local Server:** XAMPP (Apache & MySQL)

---

## Database Structure

The database (`ktm_go_db`) consists of **13 interconnected tables** organized into three core modules:
- **Account & Security:** `users`, `activity_logs`
- **Rail Operations & Ticketing:** `trains`, `stations`, `schedules`, `bookings`, `booking_passengers`, `payments`
- **Gamification & Community:** `railpoints`, `rewards`, `user_vouchers`, `user_badges`, `lost_found_items`

*(You can add your ERD screenshot here by uploading the image to GitHub and linking it as `![ERD](path/to/erd.png)`.)*

---

## How to Run Locally (XAMPP)

1. **Clone or download** this repository into your XAMPP `htdocs` folder:
   ```text
   C:\xampp\htdocs\KTM_GO_SYSTEM
