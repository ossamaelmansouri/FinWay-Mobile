# FinWay : version web

`index.html` est l'application complète (sans framework). Ouverte directement (double-clic) ou en aperçu en ligne,
elle fonctionne en démonstration : les données restent en mémoire et disparaissent au rechargement.

## Enregistrer les données dans le MySQL de XAMPP

Servie par XAMPP, la page enregistre tout dans la base `finway_web` grâce à `api/finway.php` :
trajets, demandes, conversations et messages, notifications, envois d'objets, annonces, profil.

1. Dans le panneau de contrôle XAMPP, démarrer **Apache** et **MySQL**.
2. Rendre ce dossier visible par Apache, au choix :
   - copier le dossier `web` dans `C:\xampp\htdocs\` et le renommer `finway` ;
   - ou, pour que vos modifications soient prises en compte directement, créer un lien
     (invite de commandes **en administrateur**) :
     ```
     mklink /J C:\xampp\htdocs\finway C:\Users\elman\Desktop\FinWay_app\web
     ```
3. Ouvrir http://localhost/finway/

La base `finway_web` et ses tables sont créées automatiquement au premier chargement.
En bas de la page des 3 modes, un point vert indique « Données enregistrées dans MySQL (XAMPP) »,
avec un bouton pour vider la base.

Vérifier l'API : http://localhost/finway/api/finway.php?action=ping
Voir les données : http://localhost/phpmyadmin, base `finway_web`.

| Table | Contenu |
|---|---|
| `trips` | trajets (ville, type, départ, places, prix, prix fixe ou non) |
| `requests` | demandes de place ou d'envoi, statut, prix proposé et convenu, paiement |
| `conversations`, `messages` | une conversation par demande acceptée, et ses messages |
| `notifications` | notifications reçues |
| `parcels` | envois d'objets (photos réduites incluses) |
| `announcements` | trajets recherchés à l'avance |
| `settings` | profil, disponibilités aux lignes à prix fixe, avis donnés |

Chaque table garde aussi l'objet complet dans la colonne `data` (JSON). Le schéma est dans `api/schema.sql`
(phpMyAdmin > Importer, pour le créer à la main ou le montrer dans le rapport).

Connexion : `api/config.php` (root sans mot de passe, comme XAMPP par défaut). Si vous avez mis un mot de passe
à root dans XAMPP, renseignez-le dans ce fichier.

Les trajets de démonstration (conducteurs simulés) sont recréés à chaque ouverture et ne sont enregistrés
que s'ils sont liés à une de vos demandes.
