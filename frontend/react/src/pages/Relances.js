import { useState } from "react";
import { exporterDocumentPDF } from "../utils/exportPdf";

function Relances({
  factures,
  clients,
  paiements,
  relances = [],
  onAjouterRelance,
  onModifierRelance,
  onSupprimerRelance,
  lectureSeule = false,
}) {
  const [factureSelectionnee, setFactureSelectionnee] = useState("");
  const [dateRelance, setDateRelance] = useState("");
  
  function convertirEnNombre(valeur) {
    const nombre = Number(valeur);
    return Number.isFinite(nombre) ? nombre : 0;
  }

  function formaterMontant(montant) {
    return `${convertirEnNombre(montant).toLocaleString("fr-FR", {
      minimumFractionDigits: 2,
      maximumFractionDigits: 2,
    })} DH`;
  }

  function lireDate(date) {
    if (!date) return null;

    const resultat = new Date(`${date}T00:00:00`);

    return Number.isNaN(resultat.getTime()) ? null : resultat;
  }

  function factureAnnulee(facture) {
    return ["Annulée", "Annulee", "Cancelled", "Canceled"].includes(
      facture.statut
    );
  }

  function informationsClient(facture) {
    if (facture.clientSnapshot) {
      return {
        nom: facture.clientSnapshot.nom || "Client inconnu",
        email: facture.clientSnapshot.email || "Non renseigné",
        telephone:
          facture.clientSnapshot.telephone || "Non renseigné",
      };
    }

    const client = clients.find(
      (item) => item.id === facture.clientId
    );

    return {
      nom: client?.nom || "Client inconnu",
      email: client?.email || "Non renseigné",
      telephone: client?.telephone || "Non renseigné",
    };
  }

  function totalPaye(facture) {
    return paiements
      .filter(
        (paiement) =>
          String(paiement.factureId) === String(facture.id)
      )
      .reduce(
        (total, paiement) =>
          total + Math.max(0, convertirEnNombre(paiement.montant)),
        0
      );
  }

  function montantRestant(facture) {
    return Math.max(
      0,
      convertirEnNombre(facture.montant) - totalPaye(facture)
    );
  }

  function statutRelance(facture) {
    const echeance = lireDate(facture.dateEcheance);

    if (!echeance) {
      return "À relancer";
    }

    const aujourdHui = new Date();
    aujourdHui.setHours(0, 0, 0, 0);

    return echeance < aujourdHui ? "En retard" : "À relancer";
  }


  const facturesARelancer = factures.filter(
    (facture) =>
      !factureAnnulee(facture) && montantRestant(facture) > 0
  );



  function exporterRelancePDF(facture) {
    const client = informationsClient(facture);
    const montantPaye = totalPaye(facture);
    const restant = montantRestant(facture);
    const dateRelance = new Date().toLocaleDateString("fr-FR");

    exporterDocumentPDF({
      titre: "Relance de paiement",
      numero: `REL-${facture.numero || facture.id}`,
      description:
        "Rappel concernant le règlement du solde restant de la facture ci-dessous.",
      nomFichier: `relance-${facture.numero || facture.id}`,
      sections: [
        {
          titre: "Destinataire",
          champs: [
            { label: "Client", valeur: client.nom },
            { label: "Email", valeur: client.email },
            { label: "Téléphone", valeur: client.telephone },
          ],
        },
        {
          titre: "Détails de la relance",
          champs: [
            {
              label: "Référence de relance",
              valeur: `REL-${facture.numero || facture.id}`,
            },
            {
              label: "Date de relance",
              valeur: dateRelance,
            },
            {
              label: "Statut de la relance",
              valeur: statutRelance(facture),
            },
          ],
        },
        {
          titre: "Détails de la facture",
          champs: [
            { label: "Numéro de facture", valeur: facture.numero },
            {
              label: "Date de facture",
              valeur: facture.date || "Non définie",
            },
            {
              label: "Date d'échéance",
              valeur: facture.dateEcheance || "Non définie",
            },
            {
              label: "Montant total de la facture",
              valeur: formaterMontant(facture.montant),
            },
            {
              label: "Montant déjà payé",
              valeur: formaterMontant(montantPaye),
            },
            {
              label: "Montant restant dû",
              valeur: formaterMontant(restant),
            },
            {
              label: "Statut de paiement",
              valeur: facture.statut || "En attente",
            },
          ],
        },
      ],
      pied:
        "Merci de procéder au règlement du solde restant. Document généré avec GestionPro.",
    });
  }

  return (
    <section>
      <h1>Relances clients</h1>

      <p className="sous-titre">
        Consultez les soldes restant dus et préparez les relances de paiement.
      </p>

      {lectureSeule && (
        <p className="message-info">
          Mode consultation : vous pouvez consulter les factures impayées,
          mais vous ne pouvez pas préparer de relances.
        </p>
      )}

      <div className="carte">
        <h2>
          Factures à relancer ({facturesARelancer.length})
        </h2>

        {!lectureSeule && (
        <form
          onSubmit={async (e) => {
            e.preventDefault();

            if (!factureSelectionnee || !dateRelance) {
              alert("Veuillez sélectionner une facture et une date.");
              return;
            }

            await onAjouterRelance({
              factureId: factureSelectionnee,
              dateRelance,
            });

            setFactureSelectionnee("");
            setDateRelance("");
          }}
          className="formulaire-relance"
        >

          <div className="champ-relance">
            <label htmlFor="facture-relance">Facture à relancer</label>
            <select
              id="facture-relance"
              value={factureSelectionnee}
              onChange={(e) => setFactureSelectionnee(e.target.value)}
              required
            >
              <option value="">Sélectionner une facture</option>
              {facturesARelancer.map((facture) => (
                <option key={facture.id} value={facture.id}>
                  {facture.numero} — {formaterMontant(montantRestant(facture))}
                </option>
              ))}
            </select>
          </div>

          <div className="champ-relance">
            <label htmlFor="date-relance">Date de relance</label>
            <input
              id="date-relance"
              type="date"
              value={dateRelance}
              onChange={(e) => setDateRelance(e.target.value)}
              required
            />
          </div>

          <button type="submit" className="bouton">
            Ajouter une relance
          </button>

        </form>
      )}

        {facturesARelancer.length === 0 ? (
          <p className="message-succes">
            Toutes les factures éligibles sont entièrement payées.
          </p>
        ) : (
          <div className="table-responsive">
            <table>
              <thead>
                <tr>
                  <th>Référence relance</th>
                  <th>Client</th>
                  <th>Facture</th>
                  <th>Montant facture</th>
                  <th>Déjà payé</th>
                  <th>Reste dû</th>
                  <th>Échéance</th>
                  <th>Date relance</th>
                  <th>Statut</th>
                  <th>Action</th>
                </tr>
              </thead>

              <tbody>
                {relances
                  .filter((relance) => {
                    const facture = factures.find(
                      (item) => String(item.id) === String(relance.factureId)
                    );

                    return (
                      facture &&
                      !factureAnnulee(facture) &&
                      montantRestant(facture) > 0
                    );
                  })
                  .map((relance) => {
                    const facture = factures.find(
                      (item) => String(item.id) === String(relance.factureId)
                    );

                    const client = informationsClient(facture);
                    const montantPaye = totalPaye(facture);
                    const restant = montantRestant(facture);

                    return (
                      <tr key={relance.id}>
                        <td>REL-{relance.id}</td>
                        <td>{client.nom}</td>
                        <td>{facture.numero}</td>
                        <td>{formaterMontant(facture.montant)}</td>
                        <td>{formaterMontant(montantPaye)}</td>
                        <td>
                          <strong>{formaterMontant(restant)}</strong>
                        </td>
                        <td>{facture.dateEcheance || "Non définie"}</td>
                        <td>
                          {relance.dateRelance
                            ? new Date(relance.dateRelance).toLocaleDateString("fr-FR")
                            : "Non définie"}
                        </td>
                        <td>
                          {lectureSeule ? (
                            relance.statut
                          ) : (
                            <select
                              value={relance.statut}
                              onChange={(e) =>
                                onModifierRelance(relance.id, e.target.value)
                              }
                            >
                              <option value={relance.statut}>
                                {relance.statut}
                              </option>

                              {(relance.statut === "En attente"
                                ? ["Envoyée", "Traitée", "Annulée"]
                                : relance.statut === "Envoyée"
                                  ? ["Traitée", "Annulée"]
                                  : []
                              ).map((statut) => (
                                <option key={statut} value={statut}>
                                  {statut}
                                </option>
                              ))}
                            </select>
                          )}
                        </td>
                        <td>
                          <div className="actions-facture">
                            <button
                              type="button"
                              className="bouton petit bouton-pdf"
                              onClick={() => exporterRelancePDF(facture)}
                            >
                              PDF
                            </button>

                            {!lectureSeule && (
                              <button
                                type="button"
                                className="bouton petit bouton-danger"
                                onClick={() => onSupprimerRelance(relance.id)}
                              >
                                Supprimer
                              </button>
                            )}
                          </div>
                        </td>
                      </tr>
                    );
                  })}
              </tbody>
            </table>
          </div>
        )}
      </div>
    </section>
  );
}

export default Relances;