
import { apiRequest } from "../services/api";

function useDevis({
  devis,
  setDevis,
  setFactures,
  autoriserModificationClient,
  ajouterNotification,
}) {
  // AJOUTER UN DEVIS
  async function ajouterDevis(nouveauDevis) {
    if (!autoriserModificationClient(nouveauDevis.clientId)) return;

    try {
      const response = await apiRequest("/devis", {
        method: "POST",
        body: JSON.stringify({
          client_id: nouveauDevis.clientId,
          date: nouveauDevis.date,
          statut: "En attente",
          details: nouveauDevis.lignes.map((ligne) => ({
            produit_id: ligne.produitId || null,
            nom: ligne.nom,
            reference: ligne.reference,
            marque: ligne.marque,
            processeur: ligne.processeur,
            ram: ligne.ram,
            stockage: ligne.stockage,
            carte_graphique: ligne.carteGraphique,
            taille_ecran: ligne.tailleEcran,
            prix_catalogue: ligne.prixCatalogue,
            prix_unitaire: ligne.prixUnitaire,
            quantite: ligne.quantite,
          })),
        }),
      });

      const item = response.data;

      const nouveauDevisEnregistre = {
        ...item,
        clientId: item.client_id,
        factureId: item.facture?.id || null,
        lignes: (item.details || []).map((ligne) => ({
          ...ligne,
          produitId: ligne.produit_id,
          prixCatalogue: ligne.prix_catalogue,
          prixUnitaire: ligne.prix_unitaire,
          carteGraphique: ligne.carte_graphique || "",
          tailleEcran: ligne.taille_ecran || "",
        })),
      };

      setDevis((anciensDevis) => [
        ...anciensDevis,
        nouveauDevisEnregistre,
      ]);

      ajouterNotification(
        "Nouveau devis",
        `Le devis ${item.numero || ""} a été créé.`,
        item.client_id
      );
    } catch (error) {
      alert(error.message);
    }
  }

  // CHANGER LE STATUT D'UN DEVIS
  async function changerStatutDevis(id, nouveauStatut) {
    const devisSelectionne = devis.find(
      (item) => String(item.id) === String(id)
    );

    if (!devisSelectionne) return;

    if (!autoriserModificationClient(devisSelectionne.clientId)) {
      return;
    }

    try {
      const response = await apiRequest(`/devis/${id}/status`, {
        method: "PATCH",
        body: JSON.stringify({
          statut: nouveauStatut,
        }),
      });

      const item = response.data;

      setDevis((anciensDevis) =>
        anciensDevis.map((ancien) =>
          String(ancien.id) === String(id)
            ? {
                ...ancien,
                statut: item.statut,
              }
            : ancien
        )
      );
    } catch (error) {
      alert(error.message);
    }
  }

  // CONVERTIR UN DEVIS EN FACTURE
  // Échéance automatique fixée à 30 jours.
  async function convertirDevisEnFacture(id) {
    const devisSelectionne = devis.find(
      (item) => String(item.id) === String(id)
    );

    if (!devisSelectionne) return;

    if (!autoriserModificationClient(devisSelectionne.clientId)) {
      return;
    }

    if (devisSelectionne.statut !== "Accepté") {
      alert("Seuls les devis acceptés peuvent être convertis.");
      return;
    }

    if (devisSelectionne.factureId) {
      alert("Ce devis a déjà été converti en facture.");
      return;
    }

    try {
      const response = await apiRequest(`/devis/${id}/convert`, {
        method: "POST",
        body: JSON.stringify({}),
      });

      const item = response.data;

      const nouvelleFacture = {
        ...item,
        clientId: item.client_id,
        devisId: item.devis_id,
        date: item.date_emission,
        dateEcheance: item.date_echeance,
        clientSnapshot: item.client_snapshot,
        lignes: (item.details || []).map((ligne) => ({
          ...ligne,
          produitId: ligne.produit_id,
          prixCatalogue: ligne.prix_catalogue,
          prixUnitaire: ligne.prix_unitaire,
          carteGraphique: ligne.carte_graphique || "",
          tailleEcran: ligne.taille_ecran || "",
        })),
      };

      setFactures((anciennesFactures) => [
        ...anciennesFactures,
        nouvelleFacture,
      ]);

      setDevis((anciensDevis) =>
        anciensDevis.map((ancien) =>
          String(ancien.id) === String(id)
            ? {
                ...ancien,
                statut: "Converti",
                factureId: nouvelleFacture.id,
              }
            : ancien
        )
      );

      ajouterNotification(
        "Facture créée",
        `Le devis ${devisSelectionne.numero || ""} a été converti en facture.`,
        devisSelectionne.clientId
      );
    } catch (error) {
      alert(error.message);
    }
  }

  // MODIFIER UN DEVIS
  async function modifierDevis(id, donnees) {
    const devisSelectionne = devis.find(
      (item) => String(item.id) === String(id)
    );

    if (!devisSelectionne) return;

    if (!autoriserModificationClient(devisSelectionne.clientId)) {
      return;
    }

    if (
      donnees.clientId !== undefined &&
      Number(donnees.clientId) !== Number(devisSelectionne.clientId) &&
      !autoriserModificationClient(donnees.clientId)
    ) {
      return;
    }

    try {
      const response = await apiRequest(`/devis/${id}`, {
        method: "PUT",
        body: JSON.stringify({
          client_id: donnees.clientId,
          date: donnees.date,
          details: donnees.lignes.map((ligne) => ({
            produit_id: ligne.produitId || null,
            nom: ligne.nom,
            reference: ligne.reference,
            marque: ligne.marque,
            processeur: ligne.processeur,
            ram: ligne.ram,
            stockage: ligne.stockage,
            carte_graphique: ligne.carteGraphique,
            taille_ecran: ligne.tailleEcran,
            prix_catalogue: ligne.prixCatalogue,
            prix_unitaire: ligne.prixUnitaire,
            quantite: ligne.quantite,
          })),
        }),
      });

      const item = response.data;

      const devisModifie = {
        ...item,
        clientId: item.client_id,
        factureId: item.facture?.id || null,
        lignes: (item.details || []).map((ligne) => ({
          ...ligne,
          produitId: ligne.produit_id,
          prixCatalogue: ligne.prix_catalogue,
          prixUnitaire: ligne.prix_unitaire,
          carteGraphique: ligne.carte_graphique || "",
          tailleEcran: ligne.taille_ecran || "",
        })),
      };

      setDevis((anciensDevis) =>
        anciensDevis.map((ancien) =>
          String(ancien.id) === String(id) ? devisModifie : ancien
        )
      );

      alert("Devis modifié avec succès.");
    } catch (error) {
      alert(error.message);
    }
  }

  // SUPPRIMER UN DEVIS
  async function supprimerDevis(id) {
    const devisSelectionne = devis.find(
      (item) => String(item.id) === String(id)
    );

    if (!devisSelectionne) return;

    if (!autoriserModificationClient(devisSelectionne.clientId)) {
      return;
    }

    if (devisSelectionne.factureId) {
      alert(
        "Impossible de supprimer ce devis : il a déjà été converti en facture."
      );
      return;
    }

    const confirmation = window.confirm(
      `Voulez-vous vraiment supprimer le devis ${devisSelectionne.numero} ?`
    );

    if (!confirmation) return;

    try {
      await apiRequest(`/devis/${id}`, {
        method: "DELETE",
      });

      setDevis((anciensDevis) =>
        anciensDevis.filter(
          (item) => String(item.id) !== String(id)
        )
      );

      alert("Devis supprimé avec succès.");
    } catch (error) {
      alert(error.message);
    }
  }

  return {
    ajouterDevis,
    changerStatutDevis,
    modifierDevis,
    supprimerDevis,
    convertirDevisEnFacture,
  };
}

export default useDevis;
