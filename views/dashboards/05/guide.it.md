# Informazioni intervento {#top}

Qui si impostano i dati dell'evento che il programma ripete nelle stampe e nei moduli:
il nome dell'intervento, il comune, il nome del campo, il logo, i modelli PDF da usare.
Si apre da *Configurazione → Informazioni intervento*; la pagina si chiama **Dati
intervento**. È una pagina da compilare *una volta, prima dell'evento*: cambiare un
valore cambia tutte le stampe che lo usano, da quel momento in poi.

## Come si usa {#come}

La pagina ha un campo per ogni parametro. Scrivi o scegli i valori e premi **Salva**:
compare **Modifiche salvate.** Vengono salvati solo i campi che hai cambiato; un valore
rifiutato resta nel campo con il motivo sotto, e gli altri si salvano lo stesso. Non c'è
un tasto per annullare: se ti sei sbagliato, correggi il campo e salva di nuovo.

Sotto ogni campo è scritto il nome del parametro, quello con cui lo richiamano i modelli
di stampa. I campi sono raccolti in riquadri; nell'installazione base sono questi:

| Riquadro | Campo | A cosa serve |
|---|---|---|
| *Dati intervento* | *Nome dell'intervento* | in testa ai report in PDF e Word |
| | *Comune* | comune dell'evento, nella stessa intestazione |
| | *Nome della segreteria* e *Nome del campo* | la dicitura «Segreteria Campo» e il nome del campo, uniti nell'intestazione dei report |
| | *Data dell'intervento* | la data che alcuni modelli di stampa riportano |
| *Loghi* | *Logo principale* e *Secondo logo* | li scegli fra le immagini già caricate (vedi [Carica loghi](guide:dashboards/06)); il principale va in testa ai report |
| *Modelli di stampa* | *Modello attestato volontari* e *mezzi* | il modello PDF degli attestati ([volontari](guide:dashboards/27), [mezzi](guide:dashboards/28)) |
| | *Modello accreditamento volontari* e *mezzi* | il modello dei moduli di accreditamento |
| | *Modello uscita per missione* | il modello del modulo di uscita per missione dei volontari |
| *Badge* | *Prefisso del codice a barre* | apre il codice del badge proposto per le nuove registrazioni |
| *GeoTracker* | *URL GeoTracker* e *Host GeoTracker* | i dati per collegare il GeoTracker, se l'installazione lo usa |

I modelli e le immagini si scelgono da un elenco: ci sono solo quelli adatti al campo.
*— nessuno —* lascia il campo vuoto, e una voce seguita da *(non trovato)* indica un
file che non c'è più.

## Prima di toccare qualcosa {#cautela}

- Salva in un punto sicuro i valori attuali (una schermata basta) o fai prima un
  [backup dell'applicazione](guide:manuale/08-chiudere#backup): le configurazioni sono incluse.
- Non cambiare i modelli a evento in corso se non serve: i documenti già stampati e
  quelli nuovi avrebbero un aspetto diverso.
