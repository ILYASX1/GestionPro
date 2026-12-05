
import { apiRequest } from "../services/api";

function useRelances({
  relances,
  factures,
  setRelances,
  autoriserModificationClient,
}) {
  // AJOUTER UNE RELANCE
  async function ajouterRelance(relance) {
    const facture = factures.find(
      (item) => String(item.id) === String(relance.factureId)
    );

    if (!facture) {
      alert("Facture introuvable.");
      return;
    }

    if (!autoriserModificationClient(facture.clientId)) return;

    try {
      const response = await apiRequest("/relances", {
        method: "POST",
        body: JSON.stringify({
          facture_id: relance.factureId,
          date_relance: relance.dateRelance,
          statut: "En attente",
        }),
      });

      const item = response.data;

      const nouvelleRelance = {
        ...item,
        factureId: Number(item.facture_id),
        dateRelance: item.date_relance,
      };

      setRelances((anciennes) => [
        ...anciennes,
        nouvelleRelance,
      ]);

      alert("Relance enregistrée avec succès !");
    } catch (error) {
      alert(error.message);
    }
  }

  // MODIFIER UNE RELANCE
  async function modifierRelance(id, nouveauStatut) {
    const relance = relances.find(
      (item) => String(item.id) === String(id)
    );

    if (!relance) {
      alert("Relance introuvable.");
      return;
    }

    const facture = factures.find(
      (item) => String(item.id) === String(relance.factureId)
    );

    if (!facture) {
      alert("Facture introuvable.");
      return;
    }

    if (!autoriserModificationClient(facture.clientId)) return;

    try {
      const response = await apiRequest(`/relances/${id}`, {
        method: "PUT",
        body: JSON.stringify({
          statut: nouveauStatut,
        }),
      });

      const item = response.data;

      setRelances((anciennes) =>
        anciennes.map((ancienne) =>
          String(ancienne.id) === String(id)
            ? {
                ...ancienne,
                ...item,
                factureId: Number(item.facture_id),
                dateRelance: item.date_relance,
              }
            : ancienne
        )
      );

      alert("Statut de la relance modifié avec succès !");
    } catch (error) {
      alert(error.message);
    }
  }

  // SUPPRIMER UNE RELANCE
  async function supprimerRelance(id) {
    const relance = relances.find(
      (item) => String(item.id) === String(id)
    );

    if (!relance) {
      alert("Relance introuvable.");
      return;
    }

    const facture = factures.find(
      (item) => String(item.id) === String(relance.factureId)
    );

    if (!facture) {
      alert("Facture introuvable.");
      return;
    }

    if (!autoriserModificationClient(facture.clientId)) return;

    const confirmation = window.confirm(
      "Voulez-vous vraiment supprimer cette relance ?"
    );

    if (!confirmation) return;

    try {
      await apiRequest(`/relances/${id}`, {
        method: "DELETE",
      });

      setRelances((anciennes) =>
        anciennes.filter(
          (ancienne) => String(ancienne.id) !== String(id)
        )
      );

      alert("Relance supprimée avec succès !");
    } catch (error) {
      alert(error.message);
    }
  }

  return {
    ajouterRelance,
    modifierRelance,
    supprimerRelance,
  };
}

export default useRelances;
