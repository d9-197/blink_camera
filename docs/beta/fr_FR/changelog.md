> 2026-12-24
  + V4.0.13
  + **Pile et Wi-Fi des caméras à pile : dernier recours sur l'ancien hôte Blink** : si les deux endpoints de la V4.0.12 échouent, le plugin réessaie l'endpoint habituel sur l'ancien hôte `rest.<region>.immedia-semi.com` (celui des versions jusqu'à la V4.0.6). Le certificat de cet hôte ne correspond pas à son nom : ce seul appel est fait **sans vérification TLS**, le jeton du compte Blink y transitant donc sans contrôle du certificat. Le log indique l'endpoint utilisé.

> 2026-12-23
  + V4.0.12
  + **Pile et Wi-Fi des caméras à pile : second endpoint Blink** : si l'endpoint habituel ne renvoie pas l'état de la caméra, le plugin essaie `/network/…/camera/…/config` (celui qu'utilise la bibliothèque blinkpy), sur le même hôte et avec vérification TLS. Celui qui répond est mémorisé et essayé en premier ensuite.
  + Le log du plugin indique, sans mode debug, quel endpoint a fourni pile et Wi-Fi, ou les codes HTTP reçus si aucun ne répond (les dernières valeurs sont alors conservées).

> 2026-12-20
  + V4.0.11
  + **Pile et Wi-Fi à 1 % et 0 sur les caméras à pile (signalé depuis la V4.0.7)** : quand Blink ne renvoie pas l'état de la caméra (erreur HTTP ou réponse incomplète), le plugin écrivait pile 1 % et Wi-Fi 0, ce qui déclenchait aussi une fausse alerte de pile faible. Il garde désormais les dernières valeurs connues et trace la réponse de Blink (statut HTTP) dans le log en mode debug.

> 2026-12-19
  + V4.0.10
  + **Historique : ouverture plus rapide et plus lisible** :
  + L'ouverture de l'historique ne réenregistre plus l'équipement (ce qui relançait des appels à Blink) : environ 3 secondes de gagnées à chaque ouverture, même en mode « Vignettes de la caméra ».
  + Filtre par plage de date/heure (« Du … au … ») appliqué côté serveur, avant la limite du nombre maximum de vidéos : on peut donc retrouver des vidéos plus anciennes. Les téléchargements (tout ou par jour) suivent le filtre, et un jour couvert seulement en partie l'indique (« filtré de 10:00 à 14:30 »).
  + Barre d'outils réorganisée : nombre de médias affiché à droite des boutons de mode, avec une explication quand la liste est limitée ; nombre par jour affiché à côté de la date (« 19/12/2026 — 15 vidéos »).
  + Mode « Vignettes des vidéos » : un clic sur une vignette lance la vidéo correspondante.
  + Heures au format 14:52:27, vignettes chargées au fil du défilement.
  + Corrections : erreur JavaScript quand la caméra n'est pas connectée, titre de la fenêtre cassé par un nom de caméra contenant une apostrophe.
  + V4.0.9
  + **Page équipement : chargement plus rapide** :
  + Les listes Compte / Système / Caméra sont remplies par une seule requête asynchrone au lieu d'une quinzaine de requêtes synchrones qui bloquaient le navigateur. Le serveur n'interroge plus Blink que pour le compte de l'équipement (et non pour tous les comptes déclarés, plusieurs fois), et garde la liste des systèmes et caméras en cache 5 minutes. Le bouton « Recharger » relit les données chez Blink.
  + Le chargement n'est plus lancé deux fois à l'ouverture d'un équipement.
  + Onglet Commandes : suppression d'une requête AJAX inutile par commande.
  + Changer de compte, de système ou de caméra enregistre l'équipement en une seule sauvegarde (au lieu d'une par liste).

> 2026-12-18
  + V4.0.8
  + **Ergonomie des vues, alignées sur le modèle de plugin Jeedom 4.4** :
  + **Page du plugin** : boutons au style du core (corrects en thème sombre), champ de recherche, affichage en tableau, message quand aucun équipement n'existe. Le type de caméra et le stockage, coupés sur les cartes, sont affichés en infobulle et en mode tableau.
  + **Page équipement** : boutons regroupés, mise en page en deux colonnes (paramètres à gauche, informations Blink à droite sous forme de tableau), objets parents en arborescence, aide sur les champs, champ commentaire.
  + **Onglet Commandes** : colonnes ID et État du core, options affichées selon le type de commande, plus de couleurs de fond fixes. Les champs « retour d'état » restent disponibles dans la configuration avancée de la commande.
  + **Configuration du plugin** : sections et grille homogènes, cases à cocher de taille normale, bouton « Copier » pour l'URL du webhook, confirmation au style Jeedom.
  + Correctif : la case « Afficher la vignette de caméra s'il n'y a pas de vidéo » n'est plus cochée d'office à l'ouverture de la configuration.
  + V4.0.7
  + **Suppression des clips sur le cloud Blink rétablie (à confirmer)** : depuis le passage à l'API v4 (V4.0.3), supprimer un clip n'effaçait que le fichier local. La suppression cloud est de nouveau envoyée à Blink avec l'identifiant v4 du clip. Aucun endpoint de suppression v4 n'étant documenté, l'ancien endpoint (`/api/v1/accounts/{id}/media/delete`) est utilisé : son acceptation des identifiants v4 n'est pas encore vérifiée. Le résultat (statut et réponse de Blink) est écrit dans le log en mode debug (`deleteMediaCloud: ...`).
  + Correctif : l'identifiant est envoyé sans conversion (au-delà de `PHP_INT_MAX`, il aurait été arrondi), et le code de succès `711` est reconnu qu'il soit renvoyé en nombre ou en chaîne (il n'était reconnu qu'en chaîne).
  + **Vérification TLS réactivée sur l'API REST Blink** : les appels passent désormais par `rest-<région>.immedia-semi.com` au lieu de `rest.<région>.immedia-semi.com`. Le nouveau nom est couvert par le certificat de Blink (`*.immedia-semi.com`), la vérification du certificat est donc réactivée pour tous les appels du plugin (l'option `verify => false` n'est plus utilisée nulle part). C'est la forme d'URL déjà utilisée pour `tier_info` et par la bibliothèque blinkpy. **ATTENTION** : comme pour l'authentification depuis la V4.0.4, un serveur sans bundle de certificats CA à jour ne pourra plus joindre l'API Blink.

> 2026-11-29
  + V4.0.6
  + **Correctif** : erreur `count(): Argument #1 ($value) must be of type Countable|array, null given` à l'ouverture de la fenêtre « Comptes Blink » (introduite en V4.0.5) : le nombre de comptes était affiché avant le chargement de la configuration. Les données sont maintenant chargées avant l'en-tête, et la liste des comptes est protégée contre une valeur absente.

> 2026-11-29
  + V4.0.5
  + **Fenêtre « Comptes Blink » : ergonomie** :
  + **Ajout d'un compte** : formulaire unique (e-mail + mot de passe), validation de l'adresse et détection des doublons avant l'envoi, touche Entrée prise en compte, bouton « Ajouter et tester la connexion » (la connexion est testée dès l'ajout et le champ du code PIN s'affiche si Blink le demande). Sans mot de passe saisi, le focus est placé sur le champ du mot de passe du nouveau compte.
  + **Suppression protégée par une confirmation** : la suppression d'un compte et « Supprimer tous les comptes » (qui n'en avaient pas) demandent désormais une confirmation, avec le nombre d'équipements qui utilisent le compte concerné. « Supprimer tous les comptes » passe en rouge dans une « Zone de danger » séparée.
  + La liste affiche le nombre de comptes et un message quand elle est vide. La fenêtre est rechargée proprement après chaque ajout ou suppression.
  + Correctif : la suppression d'un compte retire maintenant réellement son entrée de la configuration (elle laissait une entrée vide).
  + Traductions anglaises des nouveaux textes de la fenêtre des comptes et des messages d'erreur AJAX (`core/i18n`).

> 2026-11-29
  + V4.0.4
  + **Correctifs de sécurité (lot 2)** :
  + **Mot de passe Blink** : la fenêtre « Comptes Blink » est réservée aux administrateurs et n'injecte plus le mot de passe déchiffré dans la page. Un champ laissé vide conserve le mot de passe enregistré (l'enregistrement d'un mot de passe vide est refusé côté serveur).
  + **Journaux** : les secrets (jetons, mots de passe, code PIN, en-têtes `Authorization`/`Bearer`, `code_verifier`) sont masqués avant écriture dans le log, ainsi que les numéros de série, adresses MAC/IP et la partie locale des adresses e-mail. Les actions AJAX ne journalisent plus les valeurs de configuration des comptes.
  + **Actions AJAX** : l'équipement (`ideq`) doit exister et appartenir au plugin, l'adresse e-mail et le code PIN sont validés, `update_cfg_account` n'accepte que les clés `pwd`, `new` et `verif`. Les réponses `getNetwork` / `getCamera` sont construites avec `json_encode` (les noms contenant des guillemets ne cassent plus la réponse).
  + **Webhook de détection** : limitation des essais de jeton invalides (10 par 5 minutes et par adresse, un appel avec le bon jeton n'est jamais bloqué), taille du corps limitée à 16 Kio, champs `source`, `timestamp`, `network_id` et `camera_id` validés. Le jeton reste accepté dans l'URL mais l'en-tête `X-Blink-Token` est à privilégier (l'URL apparaît dans les journaux des serveurs web).
  + L'identifiant de device OAuth est généré avec `random_bytes` (UUID v4) au lieu de `mt_rand`.
  + Les valeurs injectées dans le JavaScript des fenêtres Comptes et Historique sont encodées avec `json_encode`.

> 2026-11-29
  + V4.0.3
  + **Correctif majeur : nouveaux clips non détectés depuis le 19/11 (stockage cloud)** : Blink n'alimente plus l'ancien endpoint `media/changed` (v2) ; l'application officielle utilise désormais `POST /api/v4/accounts/{id}/media`. Le plugin lit maintenant cette liste (pagination par curseur `pagination_key`, 200 clips par page) et la convertit au format interne. Les clips des caméras (y compris `liveview`) sont de nouveau détectés et téléchargés.
  + **ATTENTION** : les identifiants des clips changent avec l'API v4. Après mise à jour, les derniers clips (jusqu'à `nb_max_video` par caméra) sont retéléchargés sous leur nouvel identifiant et les anciens fichiers locaux, qui ne correspondent plus à la liste du cloud, sont supprimés au nettoyage horaire.
  + La suppression d'un clip **sur le cloud Blink** n'est pas possible pour les clips v4 (l'ancien endpoint de suppression ne les connaît pas) : seul le fichier local est supprimé.
  + **Sécurité** : seul le chemin des URL de médias renvoyées par Blink est conservé, le jeton n'est jamais envoyé à un autre hôte que l'API Blink.
  + **Robustesse** : un téléchargement de média qui échoue ne laisse plus de fichier vide (qui était ensuite considéré comme présent) ; en cas d'erreur lors de la lecture de la liste des clips, aucun fichier local n'est supprimé.
  + `reformatVideoDatas()` construit le JSON avec `json_encode` (les noms de caméra contenant des guillemets ne cassent plus la liste).
  + Retrait des lignes de diagnostic temporaires `[TMP-DIAG]` et `[TMP-DIAG-V4]`.

> 2026-11-29
  + V4.0.2
  + **Détection du dernier clip (test)** : `getLastEvent()` ne lisait que la page 1 de l'API Blink `media/changed` alors que l'ordre des clips n'est pas chronologique d'une page à l'autre. Toutes les pages sont maintenant parcourues (jusqu'à une page vide, 10 maximum) et le clip le plus récent est retenu. Cache de 60 s des pages brutes pour limiter les appels à Blink. Lignes de diagnostic `[TMP-DIAG]` temporaires dans le log.
  + **Session OAuth conservée en cas d'échec temporaire du rafraîchissement** : les erreurs transitoires (réseau/DNS/timeout, 5xx, 429, 408) lors du renouvellement du jeton ou de la récupération du `tier_info` se distinguent désormais des refus réels (4xx). Une erreur transitoire conserve la session enregistrée et le rafraîchissement est retenté au cron suivant, ce qui évite de redemander un code PIN SMS (2FA) inutilement. Après 24 échecs transitoires consécutifs (environ 1 jour de panne), le plugin retombe sur une authentification OAuth complète.
  + **Correctifs de sécurité** :
  + **Vérification TLS réactivée** sur les appels d'authentification (`api.oauth.blink.com`) et `tier_info` (l'option `verify => false` a été retirée). **Exception** : les appels à l'API REST `rest.<région>.immedia-semi.com` restent sans vérification de certificat, car Blink sert pour ces hôtes un certificat qui ne correspond pas au nom (erreur cURL 60 constatée en région `prde`). **ATTENTION** : un serveur sans bundle de certificats CA à jour ne pourra plus s'authentifier auprès de Blink.
  + **Téléchargement d'archives** (`downloadFiles.php`, `downloadFilesZip.php`) : plus aucun appel au shell (`system`/`tar`), les archives sont générées en PHP. Le dossier doit se trouver dans `medias/`, le filtre est limité aux caractères `A-Z a-z 0-9 _ . * -`, le nom d'archive est assaini. Réservé aux administrateurs.
  + **Suppression de médias** : plus de `rm` via le shell, suppression en PHP limitée au dossier `medias/` du plugin.
  + **`getResource.php`** : chemin canonisé et confiné au dossier du plugin (empêche la lecture de fichiers hors plugin via `../`), le chemin demandé n'est plus affiché dans la page 404.
  + Correctif : la suppression d'un média côté cloud Blink est désormais effectuée avant la suppression du fichier local (sinon elle ne s'exécutait pas).
  + Correctif : le lien « Tout télécharger » de l'historique utilisait une variable non définie.

> 2026-07-03
  + V4.0.1
  + **Réduction drastique du volume de logs et des appels API Blink** : le cycle de rafraîchissement (`cronRefresh`) appelait jusqu'ici `getHomescreenData()` une fois par caméra (~10 appels API + 10 dumps complets du payload dans le log toutes les 5 minutes pour un compte à 10 caméras). Les données homescreen sont désormais récupérées **une seule fois par compte** et partagées entre `refreshCameraInfos()`, `getCameraThumbnail()`, `getBlinkDeviceType()` et `getLastEventDate()` pour toutes les caméras du cycle.
  + **Fin des `print_r()` de payloads bruts** dans les logs de debug (comptes, caméras, réseaux, modules de synchronisation) : remplacés par des résumés lisibles (`id`, `nom`, `statut`, `battery`, ...).
  + **Niveaux de log corrigés** : les échecs réels d'appel API (armer/désarmer caméra ou système, récupération de la liste vidéo) passent en `error` au lieu de `debug` ; un événement caméra détecté et le récapitulatif de fin de cycle cron passent en `info`. Le niveau `debug` reste réservé au diagnostic ponctuel.
  + Vérification `isset($datas['message'])` uniformisée avant toute lecture de la réponse `getHomescreenData()`, y compris dans `getCameraThumbnail()` (évite des avertissements PHP si l'API Blink répond en erreur).

> 2026-06-24
  + Fix sécurité


> 2026-04-28
  + V4.0.0
  + **Correctif majeur "Forcer le téléchargement"** : sur les comptes avec plusieurs caméras très actives, certaines caméras (ex. peu actives entre deux pics) ne récupéraient plus les vidéos les plus récentes — la pagination s'arrêtait après quelques pages "sans cette caméra" alors que d'autres pages plus loin contenaient les vidéos de la nuit/journée. Refonte de la boucle : parcours direct de l'API `/media/changed` Blink (ordre décroissant côté serveur), filtrage par caméra côté plugin, arrêt dès que `nb_max_video` vidéos sont collectées POUR la caméra. La fin réelle de pagination est détectée via la réponse brute (toutes caméras), plus via un compteur arbitraire de pages vides. Conséquence : les `N` vidéos les plus récentes sont toujours conservées, quel que soit le rythme des autres caméras.
  + Correctifs annexes dans `forceCleanup` : tri du cache de téléchargement par date (clé `<id>-<YYYY-MM-DD_HHMMSS>.mp4`) au lieu de l'URL Blink, comparaisons `array_search() === false` strictes (l'index 0 ne déclenche plus de faux négatifs sur `last.mp4`).
  + **Refonte interne** : extraction du flow OAuth dans un trait `BlinkOAuthTrait` (`core/class/BlinkOAuthTrait.php`) pour découper le fichier monolithique de la classe.
  + **Wrapper `apiCall()` centralisé** pour les appels REST authentifiés Blink : gestion automatique des codes 401 (refresh `refresh_token` + retry), 429 (respect du `Retry-After`) et 5xx (backoff + retry). `queryGet` et `queryPost` passent désormais par ce wrapper.
  + **Refresh `refresh_token` à la demande** (sur 401), en plus du cron horaire existant : plus aucun trou de service entre l'expiration du jeton et le prochain cron.
  + **Réception de notifications de détection (webhook)** : nouveau endpoint `/plugins/blink_camera/core/php/notification.php` protégé par jeton. Un service externe peut POST un payload JSON (`network_id`, `camera_id`, `source`, `timestamp`) pour déclencher immédiatement le rafraîchissement de la caméra concernée. URL et jeton visibles dans la configuration du plugin (régénérables).
  + Nouvelle commande info masquée par défaut `last_motion_event` mise à jour à chaque réception webhook (utilisable comme déclencheur de scénario sans attendre le polling).
> 2026-04-27
  + V3.2.0
  + **Migration vers le nouveau flow d'authentification OAuth 2.0 (PKCE)** suite au changement des API Blink fin 2025.
  + La connexion s'appuie désormais sur les endpoints `api.oauth.blink.com` (authorize / signin / 2fa / token) avec génération d'un `code_verifier` / `code_challenge` côté plugin.
  + Gestion d'un `refresh_token` : le plugin renouvelle automatiquement le jeton d'accès toutes les heures (cron horaire) sans redemander le code PIN.
  + Le code PIN reste demandé lors de la première connexion ou lorsqu'un nouveau device n'est pas encore validé par Blink.
  + Conservation des cookies de session (jar sérialisé) pour rester compatible avec le parcours web Next.js de Blink.
  + Récupération automatique du `tier_info` (région) après authentification.
  + **ATTENTION** : après mise à jour, il est conseillé de ressaisir mot de passe + code PIN pour chaque compte Blink afin de réinitialiser les jetons OAuth.

> 2025-09-06
  + Intégration des corrections pour PHP 8.3 (Merci Romain-Grosos)
> 2025-07-26
  + Passage en stable de la v3.0
  + **ATTENTION : CHANGEMENTS IMPORTANTS DANS CETTE VERSION NECESSITANTS UNE RECONFIGURATION DU PLUGIN ET DE VOS CAMERAS**
  + Voir ci-dessous
  
> 2024-08-15
  + V3.0.1
  + Ajout d'une config permettant de limiter la fréquence d'interrogation des serveurs Blink (toutes les minutes,toutes les 5 min., etc).
  
> 2024-04-07
  + V3.0.0
  + Version compatible Jeedom 4.4
  + Support de plusieurs comptes Blink

> 2024-01-09
  + V2.8.2
  + Correction d'un problème de connexion avec des erreurs "406 Not Acceptable"

> 2023-11-03
  + V2.8.1
  + Ajout des actions "Armer caméra" et "Désarmer caméra" sur les caméras de types "Mini" et "Doorbell"
  + Pour l'info "dernier évenement" et les dates dans la vue "historique" : Les dates sont affichées au format français si Jeedom est configuré en français (sinon le format des dates Jeedom habituel est affiché)
  + Vue historique : Ajout d'une option permettant de ne charger la vidéo que si on clique dessus.
  + [**&rarr; Voir la documentation**](https://d9-197.github.io/blink_camera/beta/fr_FR/?theme=dark)

> 2023-08-12
  + V2.8.0
  + Ajout de l'option "Largeur du widget" dans le choix de la taille de la vignette (config du plugin)
  + **Ajout du téléchargement des vidéos stockées localement.**
  + Ajout d'une page "santé"
  + **Ajout des noms des modèles de caméra dans la liste des équipements,**
  + Ajout d'un "template" pour l'info "battery" : affiche une icone "prise" lorsque le plugin détecte que la caméra est sur secteur
  + Ajout d'une loupe dans la vue "Historique" si la vignette a été réduite.
  + **L'ouverture de la vue historique est plus rapide (pas de retéléchargement des vidéos/images)**
  + **Ajout d'un bouton permettant d'ajouter toutes les caméras automatiquement**

> 2023-07-04
  + V2.7.1
  + Fix sécurité

> 2023-04-14
  + V2.7.0
  + **Ajout d'un widget spécial pour les commandes "Statut","Armer" et "Désarmer" des caméras ou systèmes.** Voir la documentation plus de détail.

> 2023-03-23
  + V2.6.0
  + Ajout d'un mode "hors ligne" : quand les serveurs Blink sont inaccessibles ou quand le mot de passe a expiré, le plugin utilise les vidéos, photos et infos déjà présentes dans Jeedom.
  <br><br>
  + Les vignettes de la caméra ("Prendre une photo") sont maintenant sauvegardées :
  + Elles sont accessibles dans la vue historique.
  + Blink ne permettant de récupérer que la dernière photo, les photos sont sauvegardées dans Jeedom au fur et à mesure qu'elles sont trouvées.
  + Exemple 1 : Si vous effacez une photo depuis la vue historique, elle ne pourra pas être retrouvée (sauf s'il s'agissait de la dernière photo de la caméra).
  + Exemple 2 : si votre Jeedom ne peut pas se connecter aux serveurs Blink pendant un certains temps, il est possible que des photos prises pendant ce temps ne soient jamais téléchargées.
  

> 2023-02-14
  + V2.5.1
  + Correction du problème d'affichage des vignettes dans la vue historique

> 2023-02-03
  + V2.5.0
  + Ajout du choix entre vignettes ou vidéos dans la vue Historique : nouveau bouton en haut de la vue historique (le dernier choix est mémorisé individuellement pour chaque caméra)

> 2023-01-17
  + V2.4.0
  + Prise en compte (partielle) des Blink Doorbell

> 2022-06-28
  + V2.3.2
  + Modification de la récupération des valeurs de température

> 2022-06-02
  + V2.3.1
  + Correctif de sécurité
  
> 2022-05-03
  + V2.3.0
  + Ajout de l'action "Prendre une photo"
  + **Sécurité** - Ajout dans la configuration du plugin de _"Bloquer l'accès aux URLs des vidéos et images sans être authentifié dans Jeedom ?"_
    - Si la case est cochée, les URLs des vidéos (et images) ne pourront être ouvertes que si l'utilisateur est déjà connecté à Jeedom
    - Si la case n'est pas cochée, les urls sont librement accessibles


> 2022-04-06
  + V2.2.0
  + Correction de l'affichage des "vignettes de la caméra"
  + Patch de sécurité

> 2022-02-17
  + V2.1.0
  + Modification de l'affichage des vignettes : possibilité d'afficher de la vignette de la caméra s'il n'y a pas de vidéo (pas disponible pour les caméra Blink Mini).
  + Correction de l'affichage des messages dans la partie configuration suite à l'arrivée de la version 4.2 de Jeedom

> 2021-02-10
  + V2.0.1
  + Corrections suite aux modifications des API de connexion Blink
  + L'authentification avec code pin envoyé par SMS n'a pas encore été testée. Donc elle peut ne pas fonctionner

> 2020-08-26
  + V2.0.0
  + Modification du plugin pour permettre l'authentification en 2 étapes (mot de passe + code envoyé par Blink par email)

> 2020-02-28
  + Correction du tri des vidéos dans la vue historique
  + Modification du nom des fichiers téléchargés depuis la vue historique

> 2020-02-26
  + Correction des URL de la dernière vidéo et de la vignette
  + Ajout de l'information sur le pourcentage de la batterie (gestion des seuils d'alerte)

> 2020-02-01 
  + Ajout des URL de la dernière vidéo et de la vignette

> 2019-10-06
  + Correction de la liste des caméras (configuration d'un équipement)

> 2019-09-19
  + Modification de la gestion de la configuration

> 2019-08-08
  + Passage en version stable

> 2019-07-21
  + Première version Beta du plugin
