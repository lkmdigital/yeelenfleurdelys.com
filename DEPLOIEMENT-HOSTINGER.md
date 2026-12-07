# Mettre le site en ligne sur Hostinger (hébergement mutualisé, sans SSH)

Tout se fait depuis **hPanel** (le tableau de bord Hostinger) et son **Gestionnaire de fichiers**.
Aucune ligne de commande sur le serveur : les commandes d'installation sont lancées par une
**tâche Cron** créée dans hPanel.

Compter environ une heure, plus le délai de propagation du domaine (de quelques minutes à 24 h)
si le domaine vient d'être acheté ou est enregistré ailleurs que chez Hostinger.

> Les intitulés des menus hPanel peuvent varier légèrement selon la version : chercher le mot
> clé indiqué (« Sites web », « Bases de données », « Cron », « SSL »…).

## Vue d'ensemble

| Étape | Où | Durée |
|---|---|---|
| A. Préparer le fichier à envoyer | Sur l'ordinateur | 3 min |
| B. Ajouter le domaine à l'hébergement | hPanel | 5 min (+ propagation) |
| C. Choisir la version de PHP | hPanel | 1 min |
| D. Créer la base de données | hPanel | 3 min |
| E. Créer l'adresse e-mail d'envoi | hPanel | 3 min |
| F. Envoyer et extraire les fichiers | Gestionnaire de fichiers | 10 min |
| G. Compléter le fichier `.env` | Gestionnaire de fichiers | 5 min |
| H. Lancer l'installation | hPanel → Cron | 5 min |
| I. Récupérer les mots de passe des comptes | Gestionnaire de fichiers | 2 min |
| J. Tâches automatiques permanentes | hPanel → Cron | 3 min |
| K. Activer le HTTPS et vérifier | hPanel + navigateur | 5 min |

---

## A. Préparer le fichier à envoyer (sur l'ordinateur)

Dans le Terminal :

```bash
cd ~/Documents/Projets/yeelenfleurdelys/plateforme
bash scripts/preparer-hostinger.sh
```

Le script compile les styles, ajoute les bibliothèques PHP et crée
**`plateforme/deploiement/yeelenfleurdelys.com.zip`** (environ 17 Mo). Il contient deux dossiers :

- `laravel/` : l'application, avec un fichier `.env` de production déjà préparé
  (clé de chiffrement générée, adresses du site, réglages e-mail Hostinger) ;
- `public_html/` : ce que voient les visiteurs (styles, icônes, images).

Ce zip contient une clé secrète : ne pas l'envoyer par e-mail ni le mettre sur GitHub
(le dossier `deploiement/` est exclu de Git).

## B. Ajouter le domaine à l'hébergement (hPanel)

1. **Sites web → Ajouter un site web** (ou « Créer un site »).
2. Choisir **site vide / autre** (pas WordPress, pas le créateur de site).
3. Saisir le domaine : `yeelenfleurdelys.com`.
4. **Si le domaine est enregistré ailleurs** (autre registraire) : chez ce registraire, remplacer
   les serveurs de noms (DNS) par ceux qu'indique hPanel, en général
   `ns1.dns-parking.com` et `ns2.dns-parking.com`. La propagation prend de quelques minutes à 24 h.
   On peut continuer les étapes suivantes pendant ce temps.

Hostinger crée alors le dossier `domains/yeelenfleurdelys.com/public_html/`.

## C. Choisir la version de PHP

**Sites web → Gérer (yeelenfleurdelys.com) → Avancé → Configuration PHP** : choisir **PHP 8.3**
(8.2 minimum). Enregistrer.

## D. Créer la base de données

**Bases de données → Bases de données MySQL** : créer une base et un utilisateur, avec un mot
de passe solide. Hostinger ajoute un préfixe, par exemple :

- nom de la base : `u123456789_yfl`
- utilisateur : `u123456789_yfl`
- mot de passe : celui que vous avez choisi

Noter ces trois valeurs (elles iront dans le `.env` à l'étape G).

## E. Créer l'adresse e-mail d'envoi

**E-mails → Comptes e-mail** : créer `reservations@yeelenfleurdelys.com` avec un mot de passe.
C'est l'adresse qui envoie les confirmations de réservation. Noter le mot de passe.

## F. Envoyer et extraire les fichiers (Gestionnaire de fichiers)

1. **Fichiers → Gestionnaire de fichiers**, puis aller dans `domains/yeelenfleurdelys.com/`
   (le dossier qui **contient** `public_html`, pas `public_html` lui-même).
2. Ouvrir `public_html/` et **supprimer ce qu'Hostinger y a mis par défaut**
   (`default.php`, `index.html`…). Revenir dans `domains/yeelenfleurdelys.com/`.
3. **Téléverser** `yeelenfleurdelys.com.zip` dans `domains/yeelenfleurdelys.com/`.
4. Clic droit sur le zip → **Extraire**, dans le dossier courant. On obtient :

   ```
   domains/yeelenfleurdelys.com/
   ├── laravel/        ← l'application (invisible depuis Internet)
   └── public_html/    ← le site
   ```

5. Supprimer le fichier zip du serveur.

## G. Compléter le fichier `.env`

Ouvrir `laravel/.env` (clic droit → **Modifier**). Si le fichier n'apparaît pas, activer
« Afficher les fichiers cachés » dans les réglages du Gestionnaire de fichiers.

Remplacer chaque `A_REMPLIR` :

```dotenv
DB_DATABASE=u123456789_yfl          # étape D
DB_USERNAME=u123456789_yfl          # étape D
DB_PASSWORD=le-mot-de-passe-de-la-base
MAIL_PASSWORD=le-mot-de-passe-de-reservations@
ADMIN_EMAIL=adresse-du-proprietaire@exemple.com   # compte administrateur créé à l'installation
```

Ne pas toucher à `APP_KEY` (déjà générée). Enregistrer.

Paiement en ligne (MaliaPay), SMS et Google Maps : leurs clés se renseignent
plus tard dans ce même fichier, quand les comptes du client sont ouverts. Sans ces clés, la
réservation fonctionne avec paiement sur place et confirmation par e-mail.

## H. Lancer l'installation (tâche Cron)

Il faut d'abord connaître le **chemin du compte** : il apparaît dans le Gestionnaire de fichiers
ou dans hPanel (« Détails du compte »), sous la forme `/home/u123456789`.

**Avancé → Tâches Cron → Personnalisé**, fréquence **chaque minute**, commande (remplacer
`u123456789` par votre identifiant) :

```
/opt/alt/php83/usr/bin/php /home/u123456789/domains/yeelenfleurdelys.com/laravel/artisan site:installer >> /home/u123456789/domains/yeelenfleurdelys.com/laravel/storage/logs/installation.log 2>&1
```

Enregistrer, attendre **2 minutes**, puis **supprimer cette tâche Cron** (elle n'a besoin de
tourner qu'une fois).

Ouvrir `laravel/storage/logs/installation.log` : il doit finir par **« Terminé. Le site est à jour. »**

| Message dans le journal | Solution |
|---|---|
| `Connexion à la base impossible` | Revoir `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD` (étape G), puis recréer la tâche Cron. |
| `Your Composer dependencies require a PHP version >= 8.2` | Le Cron utilise un PHP trop ancien : remplacer `/usr/bin/php` par `/opt/alt/php83/usr/bin/php`. |
| Fichier `installation.log` absent | Vérifier le chemin `/home/u…` dans la commande. |

## I. Récupérer les mots de passe des comptes

Le même fichier `installation.log` contient un tableau **« Comptes créés »** : le compte
administrateur et un compte gérant par établissement, avec leur mot de passe (affiché une seule fois).

1. Copier ce tableau dans un endroit sûr (gestionnaire de mots de passe).
2. **Supprimer `installation.log`** du serveur.
3. Transmettre à chaque gérant ses accès ; chacun change son mot de passe dans
   Paramètres → Sécurité.

## J. Tâches automatiques permanentes (Cron)

Créer **deux** tâches Cron, fréquence **chaque minute**, qu'on laisse en place :

```
/opt/alt/php83/usr/bin/php /home/u123456789/domains/yeelenfleurdelys.com/laravel/artisan schedule:run >> /dev/null 2>&1
```

```
/opt/alt/php83/usr/bin/php /home/u123456789/domains/yeelenfleurdelys.com/laravel/artisan queue:work --stop-when-empty --max-time=50 >> /dev/null 2>&1
```

La première gère les rappels, annulations automatiques et vérifications de paiement ; la seconde
envoie les e-mails et messages en attente.

## K. Activer le HTTPS et vérifier

1. **Sécurité → SSL** : vérifier que le certificat de `yeelenfleurdelys.com` est actif (Hostinger
   l'installe en général tout seul une fois le domaine propagé) et activer **Forcer le HTTPS**.
2. Dans le navigateur, sur téléphone de préférence :
   - `https://yeelenfleurdelys.com` affiche l'accueil avec les quatre établissements et le logo ;
   - un établissement → une chambre → le calendrier et le prix s'affichent ;
   - `https://yeelenfleurdelys.com/auth/login` : connexion avec le compte administrateur.

---

## Mettre à jour le site plus tard

1. Sur l'ordinateur :

   ```bash
   cd ~/Documents/Projets/yeelenfleurdelys/plateforme
   bash scripts/preparer-hostinger.sh --maj
   ```

   Cela crée `deploiement/yeelenfleurdelys.com-maj.zip`, **sans `.env`** : le fichier du serveur
   n'est pas touché.
2. Téléverser ce zip dans `domains/yeelenfleurdelys.com/` et l'extraire en **remplaçant** les
   fichiers existants, puis supprimer le zip.
3. Recréer pour 2 minutes la tâche Cron de l'étape H (même commande), vérifier la fin de
   `installation.log`, puis supprimer la tâche. Elle applique les changements de base de
   données et vide les caches, sans toucher aux établissements ni aux comptes existants.

## Après la mise en ligne

1. Se connecter avec le compte administrateur et changer son mot de passe.
2. Pour chaque établissement : ajouter les vraies photos, compléter les tarifs des résidences
   Yeelen et activer les chambres.
3. Relire les mentions légales (Admin → Mentions légales).
4. Faire une réservation test de bout en bout sur chaque établissement.
