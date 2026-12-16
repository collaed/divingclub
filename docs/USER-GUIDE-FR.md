---
title: "DivingClub-Manager — Guide Utilisateur"
author: "ClubCEP.eu"
lang: fr
date: "Mars 2026"
---

# Guide Utilisateur — DivingClub-Manager

Guide pour les membres, instructeurs et visiteurs des clubs utilisant DivingClub-Manager.

---

## 1. Démarrage

### 1.1 Créer votre compte

1. Visitez le site du club et cliquez **S'inscrire**
2. Remplissez : prénom, nom, email, mot de passe
3. Ou cliquez sur un bouton de connexion sociale (Google, Facebook, Microsoft, X, Amazon)
4. Vérifiez votre boîte mail → cliquez sur le lien de vérification
5. C'est fait ! Votre compte démarre directement avec le rôle `member` — il n'y a pas de palier d'approbation

### 1.2 Changer de langue

Cliquez sur le drapeau dans la barre de navigation. Jusqu'à 15 langues sont disponibles (le bureau choisit lesquelles activer à l'installation) : anglais, français, allemand, luxembourgeois, portugais, italien, néerlandais, espagnol, polonais, hongrois, roumain, grec, estonien, slovaque, finnois. Votre choix est mémorisé. Pour les utilisateurs connectés, la préférence est sauvée dans le profil. Pour les invités, elle est stockée en session.

### 1.3 Installer comme application (PWA)

Le site fonctionne comme une Progressive Web App :

1. Ouvrez le site dans Chrome (Android) ou Safari (iOS)
2. Cliquez « Ajouter à l'écran d'accueil » ou l'invite d'installation
3. L'icône de l'app apparaît sur votre téléphone
4. Fonctionne hors ligne avec une page de secours

---

## 2. Votre profil

### 2.1 Informations personnelles

Allez dans **Mon Profil → onglet Info** :

- Nom, nationalité, sexe, date de naissance, lieu de naissance
- Numéros de téléphone (fixe, mobile), email du club
- Photo de profil — upload ou suppression

### 2.2 Informations privées

**Mon Profil → onglet Info privée** :

- Adresse complète (rue, code postal, ville, pays)
- Contact d'urgence (nom, téléphone, lien de parenté)

Ces informations ne sont visibles que par le bureau — ou, pour le profil d'un mineur, par son ou ses tuteurs liés (voir 2.7). Elles sont utilisées pour les situations d'urgence et les soumissions fédérales.

### 2.3 Diplômes de plongée

**Mon Profil → onglet Plongée** :

- Ajoutez votre licence fédérale (ex : FFESSM, LIFRAS, PADI) avec le numéro de licence
- Ajoutez votre niveau de certification (ex : FFESSM N2, PADI AOW, CMAS 2★) avec la date d'obtention
- Définissez votre certification principale — utilisée pour la planification des palanquées et les limites de profondeur
- Vous pouvez détenir des certifications de plusieurs fédérations simultanément

Le système inclut 105 niveaux de certification sur 11 fédérations avec des groupes d'équivalence inter-fédérations (ex : FFESSM N1 ≈ PADI OWD ≈ CMAS 1★).

### 2.4 Certificat médical

**Mon Profil → onglet Certificat médical** :

1. Uploadez votre certificat médical (PDF ou photo)
2. Sélectionnez le type : généraliste, ORL, cardiologue, ophtalmologue ou autre
3. Entrez la date d'examen
4. Attendez la vérification par le bureau

Le système suit l'expiration automatiquement selon les règles de votre fédération :

- FFESSM : GP tous les 12 mois (tous âges), ORL tous les 12 mois (40+)
- LIFRAS : GP tous les 12 mois (<40), GP tous les 6 mois (40+), Cardio tous les 24 mois (50+)

Vous recevrez des rappels par email à 30, 15, 7 et 0 jours avant l'expiration. Vous ne pouvez pas vous inscrire aux événements piscine, plongée ou formation avec un certificat expiré. Les événements sociaux sont exemptés.

### 2.5 Préférence linguistique

**Mon Profil → onglet Langue** — définissez votre langue préférée pour l'interface et les traductions d'articles.

### 2.6 Adresses email multiples

Vous pouvez avoir jusqu'à 5 adresses email liées à votre compte. L'email principal est utilisé pour la connexion et les notifications.

### 2.7 Famille ou Tuteur — lequel choisir ?

Ce sont deux outils différents pour deux situations différentes :

- **Le lien tuteur** (créé par le bureau dans Mineurs et consentement) est ce qui compte vraiment pour un enfant. Une fois lié, un tuteur peut voir et modifier les onglets Info et Info privée de cet enfant — y compris l'adresse et le contact d'urgence nécessaires à l'inscription aux événements — et l'enfant apparaît comme option rapide lors de l'inscription à un événement, de l'upload d'un certificat médical ou de la simulation de cotisation. Un enfant peut avoir **plusieurs tuteurs indépendants** (par exemple deux parents séparés) sans que ces tuteurs soient liés entre eux de quelque façon que ce soit.
- **Famille** (**Mon Profil → onglet Famille**) est un outil plus léger, en libre-service, surtout pensé pour deux *adultes* qui veulent agir l'un pour l'autre (par exemple des conjoints) — il exige la confirmation des deux personnes, et tout le monde dans le groupe le partage. Vous pouvez aussi y ajouter un mineur, mais seulement si vous êtes déjà son tuteur lié, et cela n'apporte rien que le lien tuteur n'apportait déjà.

Comme un groupe Famille est partagé, il ne peut pas représenter « deux tuteurs séparés qui ne sont pas liés entre eux » — si vous essayez d'ajouter un enfant qui appartient déjà à la Famille de quelqu'un d'autre, vous obtiendrez une erreur vous demandant de l'en retirer d'abord. Pour un enfant avec plusieurs tuteurs indépendants, n'utilisez pas Famille du tout — le lien tuteur seul suffit.

---

## 3. Naviguer dans le club

### 3.1 Page d'accueil

Après connexion, la page d'accueil affiche :

- Les derniers articles sous forme de cartes avec badges de type (Actualité, Sécurité, Formation, etc.) et bordures colorées
- Barre latérale avec les prochains événements et liens rapides
- Propositions de sortie avec formulaire de vote intégré (badge 🗳️)
- Les petites annonces ont leur propre section

### 3.2 Pages « À propos » (publiques)

Sept pages accessibles sans connexion via le menu déroulant « À propos » :

- **Programme d'entraînement** — horaires piscine, lieux, niveaux, vacances
- **Nos valeurs** — sécurité, inclusivité, environnement
- **Histoire du club** — fondation, étapes clés
- **Le Bureau** — membres élus actuels
- **Nos Instructeurs** — fiches instructeurs avec bio, spécialités, motivation
- **Nos Membres** — chiffres de l'effectif
- **Contact et réseaux** — email, adresse, Facebook, Instagram, WhatsApp

### 3.3 Articles

Cliquez sur un article pour lire le contenu complet :

- Barre d'en-tête colorée par type
- Image à la une et galerie d'images (pleine largeur, demi ou tiers avec légendes)
- Onglets de traduction — lisez dans votre langue préférée, basculez vers l'original ou toute autre langue
- Les traductions automatiques sont marquées d'un indicateur 🤖
- Commentaires filetés (jusqu'à 3 niveaux) — répondez aux commentaires des autres membres
- Navigation Précédent/Suivant entre articles (priorité aux articles du même type)
- Les articles expirés affichent un badge d'expiration

### 3.4 Calendrier

Parcourez les événements en vue mois, semaine ou jour. Les événements sont colorés par type :

- 🔵 Bleu — Entraînement piscine
- 🔵 Marine — Plongées en milieu naturel
- 🟢 Vert — Formation
- 🟣 Violet — Sessions théoriques
- 🟡 Jaune — Événements sociaux

Cliquez sur un événement pour voir les détails : lieu (lien Google Maps), instructeur, exigences de certification et inscription.

### 3.5 Annuaire des membres

**Info → Annuaire** — recherchez un membre par nom.

### 3.6 Trombinoscope

**Info → Trombinoscope** — grille photo de tous les membres.

### 3.7 Documents

**Info → Documents** — téléchargez les fichiers publics du club (statuts, PV d'AG, assurance, etc.). Les fichiers sont organisés en dossiers par le bureau.

---

## 4. Événements et inscriptions

### 4.1 S'inscrire à un événement

1. Ouvrez l'événement depuis le calendrier ou la page d'accueil
2. Vérifiez les détails (lieu, profondeur, exigences de certification)
3. Cliquez **S'inscrire**
4. Si l'événement est complet, vous êtes placé en **liste d'attente** — promotion automatique si quelqu'un annule
5. La conformité médicale est vérifiée à l'inscription — vous avez besoin d'un certificat valide pour les événements piscine/plongée/formation

### 4.2 Annuler une inscription

1. Allez dans **Mon Profil → onglet Inscriptions**
2. Cliquez sur l'événement → **Annuler l'inscription**
3. Tout paiement en attente est automatiquement supprimé
4. La personne suivante en liste d'attente est promue automatiquement

### 4.3 Groupes WhatsApp

Certains événements ont un lien de groupe WhatsApp — cherchez le bouton vert « Rejoindre le groupe WhatsApp » sur la page de l'événement.

### 4.4 Acomptes

Certains événements (surtout les sorties) ont des échéanciers d'acompte. Vous verrez les montants et dates d'échéance sur la page de l'événement.

### 4.5 Photos d'événement

Après un événement terminé, vous pouvez uploader des photos :

1. Ouvrez la page de détail de l'événement → section Photos
2. Cliquez **Choisir des fichiers** → sélectionnez les photos
3. Ajoutez une légende
4. Cochez la case de consentement RGPD si vous acceptez le partage sur les réseaux sociaux
5. Uploadez — les photos apparaissent dans la galerie, triées par score de qualité

---

## 5. Cotisations et paiements

### 5.1 Calculateur de cotisation

Visitez `/dues` (sans connexion) pour estimer votre cotisation annuelle :

1. Sélectionnez votre statut de membre (Actif, Junior, Famille, etc.)
2. Optionnellement, sélectionnez des options (niveau d'assurance, double affiliation)
3. Voyez le montant calculé avec le détail
4. Scannez le **QR code SEPA** avec votre app bancaire → virement pré-rempli avec IBAN du club, montant et communication structurée

### 5.2 Payer votre cotisation

1. Vous recevrez un email avec le montant et une communication structurée
2. Faites un virement bancaire avec la communication exacte
3. Le bureau rapproche les paiements — vous verrez le statut « Payé » sur votre profil

---

## 6. Petites annonces

### 6.1 Publier une annonce

1. Cliquez **Petites annonces** dans la navigation
2. Cliquez **Publier une annonce**
3. Remplissez : titre (ex : « Vends gilet Mares, taille M »), description (texte riche), uploadez une photo
4. Votre annonce est active pendant 30 jours

### 6.2 Gérer vos annonces

- **Prolonger** — repousser l'expiration de 30 jours
- **Supprimer** — retirer l'annonce immédiatement
- **Renouveler** — réactiver une annonce expirée

Après 25 jours, le statut passe à « Expire bientôt » (badge jaune).

---

## 7. Votes

### 7.1 Sondages simples (propositions de sortie)

Vous recevrez un email avec un lien de vote (pas besoin de connexion — le token est votre authentification) :

1. Voyez les options (ex : destinations de sortie : Croatie, Égypte, Malte)
2. Sélectionnez une ou plusieurs options (si la multi-sélection est activée)
3. Validez — vous pouvez modifier votre vote plus tard
4. Voyez les résultats en direct sous forme de barres de progression (si activé)

Les votes peuvent aussi être intégrés dans les articles de proposition de sortie — lisez l'article et votez directement.

### 7.2 Élections (scrutin secret)

Pour les élections formelles (ex : élection du bureau) :

1. Cliquez sur le lien de vote dans votre email
2. Lisez l'avertissement : « Votre vote est anonyme et irréversible »
3. Sélectionnez un candidat
4. Votez — vous ne pouvez pas modifier votre choix, et le lien entre votre token et votre bulletin est définitivement rompu
5. Les résultats sont cachés jusqu'à la clôture du vote
6. Revisiter le lien affiche « Vous avez déjà voté »

---

## 8. Fonctions instructeur

### 8.1 Calendrier de disponibilité

Si vous avez le rôle Instructeur :

1. Cliquez **Disponibilité** dans la navigation
2. Voyez la grille calendrier hebdomadaire (mois en cours, colonnes Lun–Dim)
3. Cliquez **+** sur une date pour vous marquer disponible
4. Sélectionnez le type d'activité (Piscine, Enfants, Apnée, Carrière, Théorie, etc. — 10 types colorés)
5. Vos initiales apparaissent comme badge coloré sur cette date
6. Voyez les initiales des autres instructeurs pour la coordination
7. Cliquez sur vos initiales pour retirer la disponibilité
8. Les événements du calendrier apparaissent comme badges gris pour le contexte

### 8.2 Bio instructeur

**Mon Profil → onglet Plongée → Profil instructeur** (visible uniquement pour les instructeurs) :

- Expérience et parcours (ex : « Plongeur depuis 2005, 500+ plongées loguées »)
- Spécialités et centres d'intérêt (ex : « Plongée épave, photo sous-marine, Nitrox »)
- Ce qui vous motive (ex : « Partager la passion, aider les débutants à prendre confiance »)

Ceci apparaît sur la page publique **Nos Instructeurs** — visible par tous, y compris les visiteurs non inscrits.

---

## 9. Données de plongée

### 9.1 Importer depuis votre ordinateur de plongée

Vous pouvez uploader vos plongées au format UDDF. Le système extrait : profondeur, durée, température, paliers de décompression, détection d'arrêt de sécurité.

**Instructions par marque :**

| Marque | Application | Export |
|--------|------------|--------|
| **Mares** (Genius, Puck, Quad, Smart) | App Mares SSI | Menu → Partager → UDDF |
| **Shearwater** (Perdix, Teric, Peregrine) | Shearwater Cloud | Sélectionner → Export → UDDF |
| **Suunto** (Zoop, D5, EON) | Suunto DM5 (desktop) | Fichier → Exporter → UDDF |
| **Garmin** (Descent Mk2/3, G1) | Garmin Connect | ⚠️ .fit uniquement → utiliser Subsurface |
| **Scubapro** (G2, G3, Luna) | LogTRAK | Fichier → Exporter → UDDF |
| **Aqualung/Apeks** (i330R, i770R) | DiverLog+ | Export UDDF natif |

**Subsurface** (gratuit, open source, par Linus Torvalds) lit tous les formats et peut convertir en UDDF. Téléchargez sur subsurface-divelog.org.

### 9.2 Exporter

- **Export UDDF** — téléchargez vos plongées au format universel
- **DAN DL7** — le bureau peut exporter toutes les plongées du club pour la recherche DAN sur la décompression (dan.org/PDE)

---

## 10. Confidentialité et RGPD

### 10.1 Vos paramètres de confidentialité

Allez dans **Confidentialité** pour :

- **Gestion des consentements** — accorder ou révoquer le consentement pour le traitement des données, les emails marketing et la publication de photos
- **Export de données** — télécharger toutes vos données personnelles en JSON (profil, emails, licences, métadonnées des documents, historique des consentements)
- **Effacement du compte** — demander la suppression. Vos données sont anonymisées (nom → « ERASED »), documents supprimés, liens sociaux retirés. L'enregistrement anonymisé est conservé pour l'intégrité de l'audit.

### 10.2 Consentement cookies

Les visiteurs voient une bannière de consentement cookies. Aucun suivi n'a lieu avant l'acceptation.

### 10.3 Mineurs

Pour les membres de moins de 18 ans, un tuteur doit être lié au compte. Le tuteur gère les consentements (général, événements, photos, médical) jusqu'à la majorité du membre, après quoi il gère ses propres consentements via la page Confidentialité. Un tuteur lié peut aussi remplir et modifier directement l'Info et l'Info privée du mineur (voir 2.7) — inutile d'ajouter aussi le mineur à votre Famille pour cela.

---

## 11. Recherche de binôme

1. Cliquez **Binômes** dans la navigation
2. Voyez les demandes ouvertes des autres membres
3. **Publier une demande** — « Cherche binôme pour carrière de Remerschen, samedi 10h, max 20m »
4. Les autres membres peuvent répondre avec un message
5. Contactez le binôme directement pour coordonner
6. **Fermer** la demande après la plongée

---

## 12. Articles techniques

Le club maintient une bibliothèque d'articles de théorie de plongée avec des diagrammes SVG originaux, tous disponibles en 11 langues :

### Physique
- **Principe d'Archimède** — forces de flottabilité, positive/négative/neutre
- **Loi de Mariotte (Boyle)** — relation pression et volume
- **Loi de Henry** — dissolution des gaz, saturation en azote
- **Loi de Dalton** — pressions partielles, seuils de toxicité

### Physiologie et sécurité
- **Modèles de décompression** — Haldanien vs VPM/RGBM, gradient factors
- **Narcose à l'azote** — tableau de sévérité par profondeur
- **Hyperoxie** — toxicité de l'oxygène, limites PpO₂, mnémonique VENTID
- **Barotraumatismes** — zones de squeeze, équilibrage

### Techniques pratiques
- **Équilibrage des oreilles** — 5 techniques : Valsalva, Frenzel, BTV, Toynbee, Lowry
- **Gonflage du SMB** — 3 méthodes : octopus, bouche, inflateur
- **Buddy check** — BWRAF + 4 mnémoniques alternatifs
- **Plongées successives** — consécutives vs successives, protocole palier interrompu
- **Gradient factors** — GF Low/High expliqués, réglages recommandés

### Matériel et planification
- **Guide d'export ordinateur** — instructions par marque
- **Tables MN90** — planification avec les tables de la Marine nationale
- **Nitrox** — qu'est-ce que c'est et pourquoi l'utiliser
- **Checklist pré-plongée** — ne rien oublier

### Sécurité et premiers secours
- **Signes de plongée** — communication sous-marine
- **Premiers secours** — les gestes qui sauvent en cas d'accident de plongée

---

## 13. Essai gratuit

Si vous êtes intéressé par un essai de plongée avant de vous engager :

1. Visitez `/trial` (lien depuis la page d'accueil)
2. Remplissez : nom, email, téléphone, date souhaitée, message
3. Validez — l'admin du club vous contactera pour planifier l'essai

## 14. Équipement et Prêts

### 14.1 Emprunter du matériel (Prêt rapide)

Depuis votre **Profil → Équipement**, vous pouvez emprunter du matériel du club :

1. Sélectionnez l'équipement dans les menus déroulants groupés par type (Blocs, Gilets, Détendeurs, etc.)
2. Les gilets (BCD) sont triés par proximité avec votre taille préférée (définie dans votre profil)
3. Cliquez **Emprunter** — les articles sont immédiatement marqués comme prêtés à votre nom
4. Retournez le matériel via le même onglet ou demandez à un administrateur

### 14.2 Inventaire (Admin)

Les administrateurs gèrent l'inventaire complet dans **Admin → Équipement** :

- Chaque article a un **numéro court** (marquage physique, ex. « 5 », « M01 »)
- Filtre par type, tri par colonne, recherche par nom ou numéro
- **Suivi de localisation** : Entrepôt, Piscine Merl, etc.
- **Bouton Retour** : retour en un clic depuis la liste pour les articles en prêt
- **Planification de maintenance** : règles automatiques avec calcul de la prochaine date

## 15. Documents et Bibliothèque

La section **Documents** (Ressources → Documents) donne accès aux fichiers du club :

- Les membres du bureau peuvent téléverser des fichiers organisés en dossiers
- Les fichiers peuvent être publics (visibles par tous) ou privés (bureau uniquement)

## 16. Newsletters

Les membres du bureau créent des newsletters HTML dans **Admin → Newsletters** :

1. Composez la newsletter avec l'éditeur riche
2. Soumettez pour approbation — d'autres membres du bureau valident
3. Une fois approuvée, envoyez à tous les membres ou un groupe ciblé

## 17. Notifications Push

Si vous installez l'application en PWA (Ajouter à l'écran d'accueil), vous recevez des notifications pour les mises à jour d'événements et les annonces importantes.

## 18. Calendrier de Disponibilité des Moniteurs

Les membres peuvent consulter le calendrier **Disponibilité des Moniteurs** (Calendrier → Disponibilité) :

- Voyez quels moniteurs sont disponibles pour chaque séance
- Les initiales colorées identifient chaque moniteur d'un coup d'œil

### Pour les Moniteurs

- Cliquez ➕ à côté d'un événement pour vous marquer disponible (inscription automatique)
- Cliquez ✅ pour retirer votre disponibilité
- Remplissez votre **bio moniteur** dans Profil → Plongée pour apparaître sur la page publique
