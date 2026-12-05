
import { useEffect } from "react";
import { apiRequest } from "../services/api";

function useAppData({
  utilisateurConnecte,
  setClients,
  setFactures,
  setDevis,
  setPaiements,
  setRelances,
  setProduits,
  setGestionnaires,
  setNotifications,
}) {
  // CHARGER LES GESTIONNAIRES
  useEffect(() => {
    if (
      !utilisateurConnecte ||
      utilisateurConnecte.role !== "administrateur"
    ) {
      setGestionnaires([]);
      return;
    }

    async function chargerGestionnaires() {
      try {
        const data = await apiRequest("/managers");

        setGestionnaires(
          data.managers.map((manager) => ({
            ...manager,
            nom: manager.name,
          }))
        );
      } catch (error) {
        alert(error.message);
      }
    }

    chargerGestionnaires();
  }, [utilisateurConnecte, setGestionnaires]);

  // CHARGER LES PRODUITS
  useEffect(() => {
    if (!utilisateurConnecte) {
      setProduits([]);
      return;
    }

    async function chargerProduits() {
      try {
        const response = await apiRequest("/produits");

        setProduits(
          response.data.map((produit) => ({
            ...produit,
            carteGraphique: produit.carte_graphique || "",
            prixVente: produit.prix_unitaire,
          }))
        );
      } catch (error) {
        alert(error.message);
      }
    }

    chargerProduits();
  }, [utilisateurConnecte, setProduits]);

  // CHARGER LES DEVIS
  useEffect(() => {
    if (!utilisateurConnecte) {
      setDevis([]);
      return;
    }

    async function chargerDevis() {
      try {
        const response = await apiRequest("/devis");

        setDevis(
          response.data.map((item) => ({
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
          }))
        );
      } catch (error) {
        alert(error.message);
      }
    }

    chargerDevis();
  }, [utilisateurConnecte, setDevis]);

  // CHARGER LES FACTURES
  useEffect(() => {
    if (!utilisateurConnecte) {
      setFactures([]);
      return;
    }

    async function chargerFactures() {
      try {
        const response = await apiRequest("/factures");

        setFactures(
          response.data.map((item) => ({
            ...item,
            clientId: item.client_id,
            devisId: item.devis_id,
            devisNumero: item.devis?.numero || "",
            date: item.date_emission,
            dateEcheance: item.date_echeance,
            clientSnapshot: {
              nom: item.client_snapshot?.nom || "",
              prenom: item.client_snapshot?.prenom || "",
              entreprise: item.client_snapshot?.entreprise || "",
              email: item.client_snapshot?.email || "",
              telephone: item.client_snapshot?.telephone || "",
              adresse: item.client_snapshot?.adresse || "",
            },
            lignes: (item.details || []).map((ligne) => ({
              ...ligne,
              produitId: ligne.produit_id,
              prixCatalogue: ligne.prix_catalogue,
              prixUnitaire: ligne.prix_unitaire,
              carteGraphique: ligne.carte_graphique || "",
              tailleEcran: ligne.taille_ecran || "",
            })),
          }))
        );
      } catch (error) {
        alert(error.message);
      }
    }

    chargerFactures();
  }, [utilisateurConnecte, setFactures]);

  // CHARGER LES PAIEMENTS
  useEffect(() => {
    if (!utilisateurConnecte) {
      setPaiements([]);
      return;
    }

    async function chargerPaiements() {
      try {
        const response = await apiRequest("/paiements");

        setPaiements(
          response.data.map((item) => ({
            ...item,
            factureId: Number(item.facture_id),
          }))
        );
      } catch (error) {
        alert(error.message);
      }
    }

    chargerPaiements();
  }, [utilisateurConnecte, setPaiements]);

  // CHARGER LES RELANCES
  useEffect(() => {
    if (!utilisateurConnecte) {
      setRelances([]);
      return;
    }

    async function chargerRelances() {
      try {
        const response = await apiRequest("/relances");

        setRelances(
          response.data.map((item) => ({
            ...item,
            factureId: Number(item.facture_id),
            dateRelance: item.date_relance,
          }))
        );
      } catch (error) {
        alert(error.message);
      }
    }

    chargerRelances();
  }, [utilisateurConnecte, setRelances]);

  // CHARGER LES NOTIFICATIONS
  useEffect(() => {
    if (!utilisateurConnecte) {
      setNotifications([]);
      return;
    }

    async function chargerNotifications() {
      try {
        const response = await apiRequest("/notifications");

        setNotifications(
          response.data.map((item) => ({
            ...item,
            clientId: item.client_id,
            factureId: item.facture_id,
            date: item.created_at
              ? new Date(item.created_at).toLocaleString("fr-FR")
              : "",
          }))
        );
      } catch (error) {
        alert(error.message);
      }
    }

    chargerNotifications();
  }, [utilisateurConnecte, setNotifications]);

  // CHARGER LES CLIENTS
  useEffect(() => {
    if (!utilisateurConnecte) return;

    async function chargerClients() {
      try {
        const response = await apiRequest("/clients");

        setClients(
          response.data.map((client) => ({
            ...client,
            gestionnaireId: client.user_id,
            nom: client.nom_complet || client.nom,
          }))
        );
      } catch (error) {
        alert(error.message);
      }
    }

    chargerClients();
  }, [utilisateurConnecte, setClients]);
}

export default useAppData;
