
import { apiRequest } from "../services/api";

function useProduits({
  estAdministrateur,
  setProduits,
}) {
  // AJOUTER UN PRODUIT
  async function ajouterProduit(produit) {
    if (!estAdministrateur) {
      alert("Seul l'Administrateur peut ajouter des produits.");
      return;
    }

    try {
      const response = await apiRequest("/produits", {
        method: "POST",
        body: JSON.stringify({
          reference: produit.reference,
          nom: produit.nom,
          marque: produit.marque,
          processeur: produit.processeur,
          ram: produit.ram,
          stockage: produit.stockage,
          carte_graphique: produit.carteGraphique,
          taille_ecran: produit.tailleEcran,
          prix_unitaire: produit.prixVente,
          description: produit.description || null,
        }),
      });

      const nouveauProduit = {
        ...response.data,
        carteGraphique: response.data.carte_graphique || "",
        prixVente: response.data.prix_unitaire,
      };

      setProduits((anciensProduits) => [
        ...anciensProduits,
        nouveauProduit,
      ]);
    } catch (error) {
      alert(error.message);
    }
  }

  // MODIFIER UN PRODUIT
  async function modifierProduit(id, donnees) {
    if (!estAdministrateur) {
      alert("Seul l'Administrateur peut modifier les produits.");
      return;
    }

    try {
      const response = await apiRequest(`/produits/${id}`, {
        method: "PUT",
        body: JSON.stringify({
          reference: donnees.reference,
          nom: donnees.nom,
          marque: donnees.marque,
          processeur: donnees.processeur,
          ram: donnees.ram,
          stockage: donnees.stockage,
          carte_graphique: donnees.carteGraphique,
          taille_ecran: donnees.tailleEcran,
          prix_unitaire: donnees.prixVente,
          description: donnees.description || null,
        }),
      });

      const produitModifie = {
        ...response.data,
        carteGraphique: response.data.carte_graphique || "",
        prixVente: response.data.prix_unitaire,
      };

      setProduits((anciensProduits) =>
        anciensProduits.map((produit) =>
          Number(produit.id) === Number(id)
            ? produitModifie
            : produit
        )
      );
    } catch (error) {
      alert(error.message);
    }
  }

  // SUPPRIMER UN PRODUIT
  async function supprimerProduit(id) {
    if (!estAdministrateur) {
      alert("Seul l'Administrateur peut supprimer des produits.");
      return;
    }

    try {
      await apiRequest(`/produits/${id}`, {
        method: "DELETE",
      });

      setProduits((anciensProduits) =>
        anciensProduits.filter(
          (produit) => Number(produit.id) !== Number(id)
        )
      );

      alert("Produit supprimé avec succès.");
    } catch (error) {
      alert(error.message);
    }
  }

  return {
    ajouterProduit,
    modifierProduit,
    supprimerProduit,
  };
}

export default useProduits;
