# Emailchef per Magento 2

Il modulo collega un sito Magento Open Source a una lista Emailchef tramite Consumer Key e Consumer Secret. Sincronizza clienti, ordini, iscrizioni alla newsletter e carrelli abbandonati. Puoi scegliere una lista diversa per ogni website Magento.

| Magento Open Source verificato | PHP usato nei test Docker |
| --- | --- |
| 2.4.7-p10 | 8.2 |
| 2.4.8-p5 | 8.4 |
| 2.4.9 | 8.5 |

Per Magento 1.9 usa il [modulo per Magento 1](https://github.com/dueclic/emailchef-for-magento). Per ciascuna versione di Magento 2 valgono i [requisiti di sistema di Adobe](https://experienceleague.adobe.com/en/docs/commerce-operations/installation-guide/system-requirements).

## Installazione con Composer

Esegui i comandi come utente proprietario dei file, dalla directory che contiene `bin/magento`:

```sh
composer config repositories.emailchef vcs https://github.com/dueclic/emailchef-for-magento2
composer require dueclic/module-emailchef:^1.0
```

## Installazione con ZIP

In alternativa, scarica [plugin-magento2-emailchef.zip](https://github.com/dueclic/emailchef-for-magento2/releases/latest/download/plugin-magento2-emailchef.zip) ed estrailo dalla directory principale di Magento. La release contiene anche il checksum SHA-256.

```sh
unzip -o /percorso/plugin-magento2-emailchef.zip
```

Al termine deve esistere `app/code/Dueclic/Emailchef/registration.php`. Scegli un solo metodo di installazione per ogni negozio.

## Attivazione

Dopo l’installazione con Composer o ZIP:

```sh
bin/magento module:enable Dueclic_Emailchef
bin/magento setup:upgrade
bin/magento cache:clean
bin/magento module:status Dueclic_Emailchef
```

In modalità produzione esegui anche `bin/magento setup:di:compile` e il normale deploy dei contenuti statici per le lingue del negozio, ad esempio `bin/magento setup:static-content:deploy it_IT en_US`. Il cron Magento deve essere in esecuzione. Se manca nella crontab del proprietario dei file, installalo con `bin/magento cron:install`.

## Configurazione e primo import

1. Genera una coppia di chiavi nelle [impostazioni API di Emailchef](https://app.emailchef.com/build/#/settings/apikeys). In **Stores → Configuration → Customers → Emailchef** scegli lo scope, inserisci **Consumer key** e **Consumer secret** e salva. Magento cifra entrambe le credenziali.
2. Apri **Marketing → Emailchef**, scegli il website e premi **Test connection and show mailing lists**. Seleziona una lista e premi **Use this list**, oppure creane una tramite **Create list**.
3. Abilita la sincronizzazione nella configurazione Emailchef. Imposta il ritardo carrelli (da 1 a 24 ore) e i clienti per lotto (da 1 a 200, predefinito 50). Per gli account che richiedono il doppio opt-in abilita **Customers → Newsletter → Subscription Options → Need to Confirm** in tutte le viste del website.
4. In **Marketing → Emailchef** premi **Check list fields** e **Start or resume initial import**. Il cron crea i campi mancanti e aggiorna la posizione dopo ogni lotto accettato. Il primo import comprende i clienti registrati e gli iscritti alla newsletter senza account. In caso di errore, correggi la configurazione e usa lo stesso pulsante per riprendere.

## Dati sincronizzati

- Gli eventi Magento accodano le modifiche a clienti, indirizzi di fatturazione, ordini, spedizioni e iscrizioni. Le richieste verso Emailchef vengono eseguite dal cron. Il contatto include il consenso del website, gli importi degli ordini e i prodotti acquistati.
- Il checkout standard offre una casella facoltativa per iscriversi alla newsletter, inizialmente deselezionata. Alla conclusione dell’ordine Magento gestisce la sottoscrizione e l’eventuale email di conferma.
- Per i carrelli con un indirizzo email salvato nella quote, il modulo invia prezzo unitario, nome, descrizione in testo semplice, URL e immagine del prodotto più costoso. Lo svuotamento o l’acquisto azzerano i campi del carrello.
- **Marketing → Emailchef** mostra lo stato dell’import e lo storico degli invii carrello, filtrabile per esito e conservato per 30 giorni. Gli errori di consegna vengono ritentati dopo 15 minuti. L’esito *accepted* indica l’accettazione dell’import da parte di Emailchef.

## Verifica e release

Su una installazione Magento di prova vuota, con il modulo attivo, esegui `php tests/magento2-smoke.php /percorso/magento` da un checkout del repository. Il test crea clienti, prodotti e un ordine e simula le risposte HTTP di Emailchef.

`scripts/package.sh` crea lo ZIP installabile in `dist/`. GitHub Actions verifica il contenuto e la sintassi PHP. L’invio di un tag numerico, ad esempio `1.0.0`, pubblica ZIP e checksum nella [sezione Releases](https://github.com/dueclic/emailchef-for-magento2/releases) e rende quella versione disponibile via Composer dal repository VCS.
