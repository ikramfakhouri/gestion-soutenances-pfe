# 🎓 Gestion des Soutenances PFE — ENSAH

## 📌 Description
Système de gestion des soutenances PFE de l'École Nationale des Sciences Appliquées d'Al Hoceima.

## 👨‍💻 Étudiant 1 — Auth + Dashboard + Emails
- Authentification Admin (Laravel Sanctum)
- Dashboard statistiques
- Notifications email automatiques (Gmail)

---

## 🚀 Installation

### Backend (Laravel)
```bash
git clone <repo>
cd gestion_backend_soutenance
composer install
cp .env.example .env
php artisan key:generate
php artisan migrate
php artisan db:seed --class=AdminSeeder
php artisan serve
```

### Frontend (Angular)
```bash
cd gestion-frontend
npm install
ng serve
```

---

## 🔐 Compte Admin par défaut
| Champ | Valeur |
|-------|--------|
| Email | admin@ensah.ma |
| Password | Admin@1234 |

---

## 📡 API Endpoints

### Auth
| Méthode | URL | Description | Auth |
|---------|-----|-------------|------|
| POST | /api/login | Connexion admin | ❌ |
| POST | /api/logout | Déconnexion | ✅ |
| GET | /api/me | Profil connecté | ✅ |

### Dashboard
| Méthode | URL | Description | Auth |
|---------|-----|-------------|------|
| GET | /api/dashboard/stats | Statistiques générales | ✅ |

### Emails
| Méthode | URL | Description | Auth |
|---------|-----|-------------|------|
| POST | /api/send-convocation | Envoyer 1 convocation | ✅ |
| POST | /api/send-all-convocations | Envoyer toutes les convocations | ✅ |

---

## 📋 Exemples de requêtes

### Login
```json
POST /api/login
{
    "email": "admin@ensah.ma",
    "password": "Admin@1234"
}
```

### Envoyer une convocation
```json
POST /api/send-convocation
Authorization: Bearer TOKEN

{
    "etudiant_nom": "Ahmed Alami",
    "etudiant_email": "ahmed@gmail.com",
    "encadrant_nom": "Prof. Hassan",
    "salle": "Salle A101",
    "date": "2026-06-15",
    "heure": "10:00"
}
```

### Envoyer toutes les convocations
```json
POST /api/send-all-convocations
Authorization: Bearer TOKEN

{
    "convocations": [
        {
            "etudiant_nom": "Ahmed Alami",
            "etudiant_email": "ahmed@gmail.com",
            "encadrant_nom": "Prof. Hassan",
            "salle": "Salle A101",
            "date": "2026-06-15",
            "heure": "10:00"
        },
        {
            "etudiant_nom": "Sara Benali",
            "etudiant_email": "sara@gmail.com",
            "encadrant_nom": "Prof. Karim",
            "salle": "Salle B202",
            "date": "2026-06-15",
            "heure": "11:00"
        }
    ]
}
```

---

## 🛠️ Technologies utilisées
| Technologie | Version | Usage |
|-------------|---------|-------|
| Laravel | 11 | Backend API |
| Angular | 21 | Frontend |
| Laravel Sanctum | 4.3 | Authentification |
| MySQL | 8 | Base de données |
| Chart.js | latest | Graphiques |
| Gmail SMTP | - | Envoi emails |

---

## 📁 Structure du projet

### Backend