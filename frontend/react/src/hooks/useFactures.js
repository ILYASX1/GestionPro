
import { apiRequest } from "../services/api";

function useFactures({
  factures,
  setFactures,
  autoriserModificationClient,
  ajouterNotification,
}) {
  // AJOUTER UNE FACTURE
  async function ajouterFacture(facture) {
    if (!autoriserModificationClient(facture.clientId)) return;

    try {
      const response = await apiRequest("/factures", {
        method: "POST",
        body: JSON.stringify({
          client_id: facture.clientId,
          date_emission: facture.dateEmission,
          date_echeance: facture.dateEcheance,

          details: facture.lignes.map((ligne) => ({
            produit_id: ligne.produitId,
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

      setFactures((anciennesFactures) => [
        ...anciennesFactures,
        {
          ...item,
          clientId: item.client_id,
          devisId: item.devis_id,
          date: item.date_emission,
          dateEcheance: item.date_echeance,
          lignes: (item.details || []).map((ligne) => ({
            ...ligne,
            produitId: ligne.produit_id,
            prixCatalogue: ligne.prix_catalogue,
            prixUnitaire: ligne.prix_unitaire,
            carteGraphique: ligne.carte_graphique || "",
            tailleEcran: ligne.taille_ecran || "",
          })),
        },
      ]);

      ajouterNotification(
        "Nouvelle facture",
        `La facture ${item.numero || ""} a été créée.`,
        facture.clientId
      );

      alert("Facture créée avec succès !");
    } catch (error) {
      alert(error.message);
    }
  }

  // MODIFIER UNE FACTURE
  async function modifierFacture(id, donnees) {
    const facture = factures.find(
      (item) => String(item.id) === String(id)
    );

    if (!facture) return;

    if (!autoriserModificationClient(facture.clientId)) return;

    if (
      donnees.clientId !== undefined &&
      donnees.clientId !== facture.clientId &&
      !autoriserModificationClient(donnees.clientId)
    ) {
      return;
    }

    try {
      const response = await apiRequest(`/factures/${id}`, {
        method: "PUT",
        body: JSON.stringify({
          client_id: donnees.clientId,
          date_emission: donnees.dateEmission,
          date_echeance: donnees.dateEcheance,

          details: donnees.lignes.map((ligne) => ({
            produit_id: ligne.produitId,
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

      setFactures((anciennesFactures) =>
        anciennesFactures.map((ancienne) =>
          String(ancienne.id) === String(id)
            ? {
                ...ancienne,
                ...item,
                clientId: item.client_id,
                date: item.date_emission,
                dateEcheance: item.date_echeance,
                lignes: (item.details || []).map((ligne) => ({
                  ...ligne,
                  produitId: ligne.produit_id,
                  prixCatalogue: ligne.prix_catalogue,
                  prixUnitaire: ligne.prix_unitaire,
                  carteGraphique: ligne.carte_graphique || "",
                  tailleEcran: ligne.taille_ecran || "",
                })),
              }
            : ancienne
        )
      );

      alert("Facture modifiée avec succès !");
    } catch (error) {
      alert(error.message);
    }
  }

  // CHANGER LE STATUT D'UNE FACTURE
  async function changerStatutFacture(id, nouveauStatut) {
    const factureSelectionnee = factures.find(
      (item) => String(item.id) === String(id)
    );

    if (!factureSelectionnee) return;

    if (!autoriserModificationClient(factureSelectionnee.clientId)) {
      return;
    }

    try {
      const response = await apiRequest(`/factures/${id}/status`, {
        method: "PATCH",
        body: JSON.stringify({
          statut: nouveauStatut,
        }),
      });

      const item = response.data;

      setFactures((anciennesFactures) =>
        anciennesFactures.map((ancienne) =>
          String(ancienne.id) === String(id)
            ? {
                ...ancienne,
                statut: item.statut,
              }
            : ancienne
        )
      );
    } catch (error) {
      alert(error.message);
    }
  }

  return {
    ajouterFacture,
    modifierFacture,
    changerStatutFacture,
  };
}

export default useFactures;
