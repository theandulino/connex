# CONNEX — LBS1 Salzburg

**The digital learning and connecting platform for LBS1 Salzburg.**

CONNEX is a school-focused digital platform designed to bring students together, provide access to learning resources, and make everyday school life easier through a central online space.

The platform aims to combine learning, communication, personal profiles and school-related information in one place.

> **Always Online.**

## About

CONNEX is being developed as a digital platform for the community of Landesberufsschule 1 Salzburg (LBS1).

The goal is to create a place where students can:

- Access learning materials
- Connect with other students
- Communicate and chat
- Manage their profiles
- Stay informed
- Access useful school-related resources

## Features

### Account System
- Login
- Registration
- Password recovery
- Account management

### Community — MyLBS
- Friends system
- Add and remove friends
- Chat
- Personal profiles
- User settings

### Learning
- Learning materials
- Digital resources
- Class-related learning content

### Administration
- Admin overview
- Platform settings
- Administrative tools

### Feedback
- Feedback system for users

## Project Structure

```text
connex/
├── account/
│   ├── feedback/
│   ├── forgot-password/
│   ├── login/
│   ├── register/
│   └── index.php
│
├── api/
│   └── index.php
│
├── app/
│   ├── admin/
│   │   ├── overview/
│   │   └── settings/
│   │
│   ├── assets/
│   ├── mylbs/
│   │   ├── friends/
│   │   │   ├── add/
│   │   │   ├── chat/
│   │   │   └── remove/
│   │   ├── mylessons/
│   │   ├── profile/
│   │   └── settings/
│   │
│   └── lesson-material.class/
│       └── index.php
│
├── assets/
│   └── css/
│       └── home.css
│
├── home/
│   └── index.php
│
└── index.php
```

## Technology

The project currently uses or is planned around:

- PHP
- HTML5
- CSS3
- JavaScript
- MySQL (planned / depending on implementation)

## Project Status

CONNEX is currently under development.

Features, layouts and functionality may change during development. Not all sections are necessarily functional or available yet.

## Vision

CONNEX is intended to make digital school life more connected.

Learning, communication and information should be accessible in one central platform — designed around the students and their school community.

---

**CONNEX**  
*LBS1 Salzburg*  
*Always Online.*
