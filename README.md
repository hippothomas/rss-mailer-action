# RSS Mailer (GitHub Action)

Action GitHub en PHP, sans IA : récupère les nouveaux liens des flux RSS d'un `config.yaml` et les
envoie par mail. C'est tout.

Ce repo contient uniquement l'action réutilisable (`action.yml` + code PHP). Ton `config.yaml`,
tes flux et tes secrets restent dans ton propre repo (ex. `hippothomas/newsletter`) : tu n'as qu'à
pointer ton workflow dessus.

## Fonctionnement

1. Chaque flux RSS/Atom de `sources.rss` (dans le `config.yaml` du repo appelant) est téléchargé
   et parsé.
2. Les liens déjà envoyés sont retenus dans `state/seen.json`, **dans le repo appelant** (créé et
   committé automatiquement par l'action).
3. Les liens nouveaux et publiés dans la fenêtre `newsletter.default_lookback` (ex. `48h`) sont
   envoyés dans un seul email récapitulatif via SMTP.
4. `state/seen.json` n'est mis à jour et committé qu'après un envoi réussi.

## Utilisation

Dans le repo qui contient ton `config.yaml` (ex. `hippothomas/newsletter`), il suffit de ce
workflow :

```yaml
name: Newsletter

on:
  workflow_dispatch:

permissions:
  contents: write

jobs:
  newsletter:
    runs-on: ubuntu-latest
    steps:
      - uses: actions/checkout@v4

      - uses: hippothomas/rss-mailer-action@v1
        with:
          config: config.yaml
        env:
          SMTP_HOST: ${{ secrets.SMTP_HOST }}
          SMTP_PORT: ${{ secrets.SMTP_PORT }}
          SMTP_USERNAME: ${{ secrets.SMTP_USERNAME }}
          SMTP_PASSWORD: ${{ secrets.SMTP_PASSWORD }}
          MAIL_FROM_NAME: ${{ secrets.MAIL_FROM_NAME }}
          MAIL_FROM_EMAIL: ${{ secrets.MAIL_FROM_EMAIL }}
          NEWSLETTER_RECIPIENTS: ${{ secrets.NEWSLETTER_RECIPIENTS }}
```

`permissions: contents: write` est nécessaire : l'action commit et push `state/seen.json` dans le
repo appelant pour se souvenir des liens déjà envoyés.

### Inputs

| Input | Défaut | Description |
|---|---|---|
| `config` | `config.yaml` | Chemin vers le fichier de config, dans le repo appelant |
| `state` | `state/seen.json` | Chemin du fichier d'état, dans le repo appelant |

### Config (`config.yaml`, dans le repo appelant)

Voir [`config.example.yaml`](config.example.yaml). Seules ces clés sont lues (d'autres clés
peuvent être présentes dans le fichier, comme `gemini` ou `youtube` — elles sont ignorées) :

```yaml
newsletter:
  default_lookback: 48h

mail:
  subject_prefix: "[Newsletter]"

sources:
  rss:
    - name: Mon blog préféré
      url: https://exemple.fr/rss
```

### Secrets

Requis : `SMTP_HOST`, `SMTP_PORT`, `SMTP_USERNAME`, `SMTP_PASSWORD`, `MAIL_FROM_NAME`,
`MAIL_FROM_EMAIL`, `NEWSLETTER_RECIPIENTS` (emails séparés par des virgules).

Optionnels :

| Variable | Valeurs | Défaut | Rôle |
|---|---|---|---|
| `SMTP_ENCRYPTION` | `tls` (STARTTLS) · `ssl` (SMTPS/465) · `none` | déduit du port | Chiffrement de la connexion SMTP |
| `SMTP_AUTH` | `true` · `false` | `true` | Authentification SMTP (mettre `false` pour un serveur de test) |

## Développer / tester cette action en local

Les variables sont chargées depuis un fichier `.env` (versionné, valeurs d'exemple) puis `.env.local`
(non versionné, vos vraies valeurs) via `symfony/dotenv`. Créez votre `.env.local` :

```bash
composer install
cp .env .env.local   # puis éditez .env.local
```

Aucune variable à passer en ligne de commande, tout vient de `.env.local` :

```bash
php bin/newsletter.php --config=config.example.yaml --state=/tmp/seen.json
```

> Le script n'envoie que s'il y a de **nouveaux** liens : supprimez le fichier d'état
> (`rm /tmp/seen.json`) entre deux essais pour reforcer l'envoi.

### Prévisualiser le mail avec Mailpit

[Mailpit](https://mailpit.axllent.org/) est un serveur SMTP de test qui capture les mails sans rien
envoyer vers l'extérieur. Un [`docker-compose.yml`](docker-compose.yml) est fourni :

```bash
docker compose up -d        # SMTP sur :1025, interface web sur http://localhost:8025
```

Renseignez ce bloc dans votre `.env.local` pour viser Mailpit (ni chiffrement ni auth) :

```dotenv
SMTP_HOST=127.0.0.1
SMTP_PORT=1025
SMTP_ENCRYPTION=none
SMTP_AUTH=false
```

Lancez l'envoi puis ouvrez **http://localhost:8025** pour voir le rendu du template. `docker compose
down` pour tout arrêter.
