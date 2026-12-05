
import { apiRequest } from "../services/api";

function usePaiements({
  paiements,
  factures,
  setPaiements,
  setFactures,
  autoriserModificationClient,
  ajouterNotification,
}) {
  // AJOUTER UN PAIEMENT
  async function ajouterPaiement(paiement) {
    const facture = factures.find(
      (item) => String(item.id) === String(paiement.factureId)
    );

    if (!facture) {
      alert("Facture introuvable.");
      return;
    }

    if (!autoriserModificationClient(facture.clientId)) return;

    try {
      const response = await apiRequest("/paiements", {
        method: "POST",
        body: JSON.stringify({
          facture_id: paiement.factureId,
          montant: paiement.montant,
          date: paiement.date,
          mode: paiement.mode,
        }),
      });

      const item = response.data;

      const nouveauPaiement = {
        ...item,
        factureId: Number(item.facture_id),
      };

      setPaiements((anciens) => [
        ...anciens,
        nouveauPaiement,
      ]);

      // Synchroniser le statut de la facture avec Laravel
      if (item.facture) {
        setFactures((anciennes) =>
          anciennes.map((ancienne) =>
            String(ancienne.id) === String(item.facture.id)
              ? {
                  ...ancienne,
                  statut: item.facture.statut,
                }
              : ancienne
          )
        );
      }

      ajouterNotification(
        "Paiement enregistré",
        `Un paiement de ${Number(item.montant).toFixed(2)} DH a été enregistré pour la facture ${facture.numero || ""}.`,
        facture.clientId
      );

      alert("Paiement enregistré avec succès !");
    } catch (error) {
      alert(error.message);
    }
  }

  // MODIFIER UN PAIEMENT
  async function modifierPaiement(id, donnees) {
    const paiement = paiements.find(
      (item) => String(item.id) === String(id)
    );

    if (!paiement) return;

    const facture = factures.find(
      (item) => String(item.id) === String(paiement.factureId)
    );

    if (!facture) {
      alert("La facture associée à ce paiement est introuvable.");
      return;
    }

    if (!autoriserModificationClient(facture.clientId)) return;

    try {
      const response = await apiRequest(`/paiements/${id}`, {
        method: "PUT",
        body: JSON.stringify({
          montant: donnees.montant,
          date: donnees.date,
          mode: donnees.mode,
        }),
      });

      const item = response.data;

      setPaiements((anciens) =>
        anciens.map((ancienne) =>
          String(ancienne.id) === String(id)
            ? {
                ...item,
                factureId: Number(item.facture_id),
              }
            : ancienne
        )
      );

      if (item.facture) {
        setFactures((anciennes) =>
          anciennes.map((ancienne) =>
            String(ancienne.id) === String(item.facture.id)
              ? {
                  ...ancienne,
                  statut: item.facture.statut,
                }
              : ancienne
          )
        );
      }

      alert("Paiement modifié avec succès !");
    } catch (error) {
      alert(error.message);
    }
  }

  // SUPPRIMER UN PAIEMENT
  async function supprimerPaiement(id) {
    const paiement = paiements.find(
      (item) => String(item.id) === String(id)
    );

    if (!paiement) return;

    const facture = factures.find(
      (item) => String(item.id) === String(paiement.factureId)
    );

    if (!facture) return;

    if (!autoriserModificationClient(facture.clientId)) return;

    try {
      await apiRequest(`/paiements/${id}`, {
        method: "DELETE",
      });

      setPaiements((anciens) =>
        anciens.filter(
          (item) => String(item.id) !== String(id)
        )
      );

      // Récupérer le statut recalculé par Laravel
      const response = await apiRequest(`/factures/${facture.id}`);

      setFactures((anciennes) =>
        anciennes.map((ancienne) =>
          String(ancienne.id) === String(facture.id)
            ? {
                ...ancienne,
                statut: response.data.statut,
              }
            : ancienne
        )
      );

      alert("Paiement supprimé avec succès !");
    } catch (error) {
      alert(error.message);
    }
  }

  return {
    ajouterPaiement,
    modifierPaiement,
    supprimerPaiement,
  };
}

export default usePaiements;
