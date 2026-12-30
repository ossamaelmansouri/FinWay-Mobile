-- FinWay version web : base `finway_web` dans le MySQL de XAMPP.
-- L'API (api/finway.php) crée cette base et ces tables automatiquement ; ce script sert à les créer
-- à la main dans phpMyAdmin (Importer) ou à les montrer dans le rapport.

CREATE DATABASE IF NOT EXISTS finway_web CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE finway_web;

-- Trajets publiés (par vous ou par les conducteurs simulés de la démo)
CREATE TABLE IF NOT EXISTS trips (
  id           VARCHAR(16)  NOT NULL PRIMARY KEY,
  driver       VARCHAR(40)  NOT NULL,
  city         VARCHAR(40)  NULL,
  type         VARCHAR(20)  NOT NULL,            -- immediate, planned, fixed, regular
  status       VARCHAR(20)  NOT NULL,            -- open, full, started, finished, cancelled, expired
  from_place   VARCHAR(150) NULL,
  to_place     VARCHAR(150) NULL,
  departure_at DATETIME     NULL,
  seats_total  INT          NULL,
  seats_left   INT          NULL,
  price        INT          NULL,                -- MAD par place
  locked_price TINYINT(1)   NOT NULL DEFAULT 0,  -- 1 = prix fixe, non négociable
  data         LONGTEXT     NOT NULL,            -- objet complet (itinéraire, modes de paiement...)
  updated_at   TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  KEY idx_trips_city (city), KEY idx_trips_driver (driver)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Demandes de place ou d'envoi d'objet
CREATE TABLE IF NOT EXISTS requests (
  id           VARCHAR(16) NOT NULL PRIMARY KEY,
  trip_id      VARCHAR(16) NOT NULL,
  requester    VARCHAR(40) NOT NULL,
  driver       VARCHAR(40) NOT NULL,
  type         VARCHAR(20) NOT NULL,             -- passenger, parcel
  status       VARCHAR(20) NOT NULL,             -- pending, countered, accepted, refused, expired, cancelled...
  proposed_price INT       NULL,
  agreed_price INT         NULL,
  payment      VARCHAR(20) NULL,                 -- to_pay, declared, confirmed
  data         LONGTEXT    NOT NULL,
  updated_at   TIMESTAMP   NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  KEY idx_requests_trip (trip_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Conversations (une par demande acceptée) et leurs messages
CREATE TABLE IF NOT EXISTS conversations (
  id           VARCHAR(16)  NOT NULL PRIMARY KEY,
  request_id   VARCHAR(16)  NULL,
  title        VARCHAR(255) NULL,
  data         LONGTEXT     NOT NULL,
  updated_at   TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  KEY idx_conv_request (request_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS messages (
  id              INT         NOT NULL AUTO_INCREMENT PRIMARY KEY,
  conversation_id VARCHAR(16) NOT NULL,
  position        INT         NOT NULL,
  sender          VARCHAR(40) NULL,              -- me = vous, other = l'autre personne, NULL = message système
  is_system       TINYINT(1)  NOT NULL DEFAULT 0,
  text            TEXT        NULL,
  sent_at         DATETIME    NULL,
  data            LONGTEXT    NOT NULL,
  UNIQUE KEY uq_msg (conversation_id, position),
  CONSTRAINT fk_msg_conv FOREIGN KEY (conversation_id) REFERENCES conversations (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Notifications
CREATE TABLE IF NOT EXISTS notifications (
  id         VARCHAR(16)  NOT NULL PRIMARY KEY,
  recipient  VARCHAR(40)  NOT NULL,
  title      VARCHAR(255) NOT NULL,
  body       TEXT         NULL,
  is_read    TINYINT(1)   NOT NULL DEFAULT 0,
  created_at DATETIME     NULL,
  data       LONGTEXT     NOT NULL,
  KEY idx_notif_recipient (recipient)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Envois d'objets (les photos sont dans data, en base64)
CREATE TABLE IF NOT EXISTS parcels (
  id              VARCHAR(16)  NOT NULL PRIMARY KEY,
  name            VARCHAR(150) NULL,
  size            VARCHAR(10)  NULL,             -- small, medium, large
  status          VARCHAR(20)  NOT NULL,
  recipient_name  VARCHAR(120) NULL,
  recipient_phone VARCHAR(30)  NULL,
  data            LONGTEXT     NOT NULL,
  updated_at      TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Annonces de trajet recherché (passager)
CREATE TABLE IF NOT EXISTS announcements (
  id      VARCHAR(16)  NOT NULL PRIMARY KEY,
  label   VARCHAR(255) NULL,
  matched TINYINT(1)   NOT NULL DEFAULT 0,
  data    LONGTEXT     NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Profil, disponibilités aux lignes à prix fixe, avis déjà donnés
CREATE TABLE IF NOT EXISTS settings (
  k          VARCHAR(40) NOT NULL PRIMARY KEY,
  v          LONGTEXT    NOT NULL,
  updated_at TIMESTAMP   NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Comptes : nom d'utilisateur + mot de passe chiffré (password_hash), pour les trajets réguliers privés
CREATE TABLE IF NOT EXISTS accounts (
  id            INT          NOT NULL AUTO_INCREMENT PRIMARY KEY,
  username      VARCHAR(40)  NOT NULL,
  password_hash VARCHAR(255) NOT NULL,
  created_at    TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_username (username)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Trajets réguliers : visibles et modifiables seulement par leur propriétaire
CREATE TABLE IF NOT EXISTS regular_trips (
  id         VARCHAR(16) NOT NULL PRIMARY KEY,
  account_id INT         NOT NULL,
  data       LONGTEXT    NOT NULL,
  updated_at TIMESTAMP   NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  KEY idx_reg_account (account_id),
  CONSTRAINT fk_reg_account FOREIGN KEY (account_id) REFERENCES accounts (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
