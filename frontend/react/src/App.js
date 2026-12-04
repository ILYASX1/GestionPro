import { useEffect, useRef, useState } from "react";

import {
  apiRequest,
  enregistrerToken,
  supprimerToken,
} from "./services/api";

import Menu from "./components/Menu";
import Connexion from "./pages/Connexion";
import Inscription from "./pages/Inscription";
import MonCompte from "./pages/MonCompte";

import {
} from "./data/data";

import Accueil from "./pages/Accueil";
import Clients from "./pages/Clients";
import Produits from "./pages/Produits";
import Factures from "./pages/Factures";
import Devis from "./pages/Devis";
import Paiements from "./pages/Paiements";
import Relances from "./pages/Relances";
import Administrateurs from "./pages/Administrateurs";

import "./App.css";

const CLE_COMPTES = "gestionpro_comptes";

// MIGRATION DES RÔLES (anciens rôles -> nouveaux rôles)
// super_admin -> administrateur
// admin       -> gestionnaire
// Les comptes ne sont ni supprimés ni dupliqués et toutes leurs
// autres propriétés (id, nom, email, mot de passe...) sont conservées.
function migrerComptes(comptesStockes) {
  if (!Array.isArray(comptesStockes)) {
    return [];
  }

  const comptesValides = comptesStockes.filter(
    (compte) => compte && typeof compte === "object"
  );

  const aDejaUnAdministrateur = comptesValides.some(
    (compte) =>
      compte.role === "super_admin" ||
      compte.role === "administrateur"
  );

  // Cas de sécurité : aucun compte de niveau supérieur n'existe
  // (ancien rôle "admin" attribué au tout premier compte).
  // Le premier compte "admin" devient alors l'administrateur,
  // afin que l'application ne se retrouve jamais sans administrateur.
  let indexPremierAdmin = -1;

  if (!aDejaUnAdministrateur) {
    indexPremierAdmin = comptesValides.findIndex(
      (compte) => compte.role === "admin"
    );
  }

  return comptesValides.map((compte, index) => {
    if (compte.role === "super_admin") {
      return { ...compte, role: "administrateur" };
    }

    if (compte.role === "admin") {
      return {
        ...compte,
        role:
          index === indexPremierAdmin
            ? "administrateur"
            : "gestionnaire",
      };
    }

    return compte;
  });
}

function App() {
  const [pageActive, setPageActive] = useState("Accueil");

  const [clients, setClients] = useState([]);
  const [factures, setFactures] = useState([]);
  const [devis, setDevis] = useState([]);
  const [paiements, setPaiements] = useState([]);
  const [relances, setRelances] = useState([]);
  const [produits, setProduits] = useState([]);
  const [gestionnaires, setGestionnaires] = useState([]);

  

  const [pageAuth, setPageAuth] = useState("Connexion");
  const [utilisateurConnecte, setUtilisateurConnecte] = useState(null);
  const [verificationSession, setVerificationSession] = useState(true);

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
}, [utilisateurConnecte]);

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
}, [utilisateurConnecte]);

  useEffect(() => {
    const token = localStorage.getItem("gestionpro_token");

    if (!token) {
      setVerificationSession(false);
      return;
    }

    let actif = true;

    async function restaurerSession() {
      try {
        const data = await apiRequest("/user");

        if (!actif) return;

        setUtilisateurConnecte({
          id: data.id,
          nom: data.name,
          email: data.email,
          role: data.role,
        });
      } catch (error) {
        supprimerToken();

        if (actif) {
          setUtilisateurConnecte(null);
        }
      } finally {
        if (actif) {
          setVerificationSession(false);
        }
      }
    }

    restaurerSession();

    return () => {
      actif = false;
    };
  }, []);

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
}, [utilisateurConnecte]);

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
}, [utilisateurConnecte]);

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
  }, [utilisateurConnecte]);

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
  }, [utilisateurConnecte]);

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
}, [utilisateurConnecte]);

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
}, [utilisateurConnecte]);


  const [comptes, setComptes] = useState(() => {
    try {
      const comptesStockes = JSON.parse(
        localStorage.getItem(CLE_COMPTES) || "[]"
      );

      // Les comptes migrés sont sauvegardés par l'effet ci-dessous.
      return migrerComptes(comptesStockes);
    } catch {
      return [];
    }
  });

  // NOTIFICATIONS
  const [notifications, setNotifications] = useState([]);
  const [toast, setToast] = useState(null);

  // Évite de générer plusieurs fois le même rappel automatique.
  const notificationsAutomatiquesRef = useRef(new Set());

  function afficherToast(message) {
    setToast({ id: Date.now(), message });
  }

  useEffect(() => {
    if (!toast) return;

    const minuteur = setTimeout(() => {
      setToast(null);
    }, 3500);

    return () => clearTimeout(minuteur);
  }, [toast]);

 function ajouterNotification(titre, message, clientId = null) {
  afficherToast(message);
}

  // RAPPELS AUTOMATIQUES DES ÉCHÉANCES
  // Ces rappels apparaissent dans la cloche, sans afficher de toast.

  useEffect(() => {
    const aujourdHui = new Date();
    aujourdHui.setHours(0, 0, 0, 0);

    const nouveauxRappels = [];

    factures.forEach((facture) => {
      if (!facture.dateEcheance) return;

      const dateEcheance = new Date(
        `${facture.dateEcheance}T00:00:00`
      );

      if (Number.isNaN(dateEcheance.getTime())) return;

      const totalPaye = paiements
        .filter(
          (paiement) =>
            String(paiement.factureId) === String(facture.id)
        )
        .reduce(
          (total, paiement) => total + Number(paiement.montant || 0),
          0
        );

      const montantRestant =
        Number(facture.montant || 0) - totalPaye;

      if (montantRestant <= 0) return;

      const differenceJours = Math.round(
        (dateEcheance.getTime() - aujourdHui.getTime()) /
          (1000 * 60 * 60 * 24)
      );

      let typeRappel = "";
      let titre = "";
      let message = "";

      if (differenceJours < 0) {
        typeRappel = "retard";
        titre = "Facture en retard";

        message = `La facture ${facture.numero || ""} est en retard. Reste à payer : ${montantRestant.toFixed(2)} DH.`;
      } else if (differenceJours <= 3) {
        typeRappel = "echeance-proche";
        titre = "Échéance proche";

        message =
          differenceJours === 0
            ? `La facture ${facture.numero || ""} arrive à échéance aujourd'hui. Reste à payer : ${montantRestant.toFixed(2)} DH.`
            : `La facture ${facture.numero || ""} arrive à échéance dans ${differenceJours} jour(s). Reste à payer : ${montantRestant.toFixed(2)} DH.`;
      }

      if (!typeRappel) return;

      const cleRappel = `${facture.id}-${typeRappel}-${facture.dateEcheance}`;

      if (notificationsAutomatiquesRef.current.has(cleRappel)) {
        return;
      }

      notificationsAutomatiquesRef.current.add(cleRappel);

      nouveauxRappels.push({
        id: Date.now() + Math.random(),
        titre,
        message,
        clientId: facture.clientId,
        date: new Date().toLocaleString("fr-FR"),
        lue: false,
      });
    });

    if (nouveauxRappels.length > 0) {
      setNotifications((anciennes) => [
        ...nouveauxRappels,
        ...anciennes,
      ]);
    }
  }, [factures, paiements]);

  async function marquerCommeLue(id) {
    try {
      const response = await apiRequest(`/notifications/${id}/read`, {
        method: "PATCH",
      });

      const item = response.data;

      setNotifications((anciennes) =>
        anciennes.map((notification) =>
          String(notification.id) === String(id)
            ? {
                ...notification,
                ...item,
                clientId: item.client_id,
                factureId: item.facture_id,
                lue: item.lue,
              }
            : notification
        )
      );
    } catch (error) {
      alert(error.message);
    }
  }

  async function marquerToutesCommeLues() {
    try {
      await apiRequest("/notifications/read-all", {
        method: "POST",
      });

      setNotifications((anciennes) =>
        anciennes.map((notification) => ({
          ...notification,
          lue: true,
        }))
      );
    } catch (error) {
      alert(error.message);
    }
  }
  // SAUVEGARDE DES COMPTES

  useEffect(() => {
    localStorage.setItem(
      CLE_COMPTES,
      JSON.stringify(comptes)
    );
  }, [comptes]);

  const administrateurExiste = comptes.some(
    (compte) => compte.role === "administrateur"
  );

  // Le rôle est relu depuis la liste des comptes : si le compte connecté
  // n'existe plus, aucun droit n'est accordé.
const compteConnecte = utilisateurConnecte;

const estAdministrateur =
  compteConnecte?.role === "administrateur";

const estGestionnaire =
  compteConnecte?.role === "gestionnaire";

  // DONNÉES VISIBLES SELON LE RÔLE

  const clientsVisibles = estAdministrateur
    ? clients
    : clients.filter(
        (client) =>
          estGestionnaire &&
          client.gestionnaireId === compteConnecte?.id
      );

  const idsClientsVisibles = clientsVisibles.map(
    (client) => client.id
  );

  const devisVisibles = devis.filter(
    (item) => idsClientsVisibles.includes(item.clientId)
  );

  const facturesVisibles = factures.filter(
    (facture) => idsClientsVisibles.includes(facture.clientId)
  );

  const paiementsVisibles = paiements.filter((paiement) => {
    const facture = factures.find(
      (item) => String(item.id) === String(paiement.factureId)
    );

    return (
      facture &&
      idsClientsVisibles.includes(facture.clientId)
    );
  });

  const notificationsVisibles = notifications.filter(
    (notification) =>
      estAdministrateur ||
      idsClientsVisibles.includes(notification.clientId)
  );

  const nombreNotificationsNonLues = notificationsVisibles.filter(
    (notification) => !notification.lue
  ).length;

    // AUTHENTIFICATION


  async function inscrire(nouveauCompte) {
    try {
      await apiRequest("/register-admin", {
        method: "POST",
        headers: {
          "X-Admin-Setup-Key": nouveauCompte.cleInitialisation,
        },
        body: JSON.stringify({
          name: nouveauCompte.nom.trim(),
          email: nouveauCompte.email.trim().toLowerCase(),
          password: nouveauCompte.motDePasse,
        }),
      });

      alert(
        "Compte administrateur créé avec succès. Vous pouvez maintenant vous connecter."
      );

      setPageAuth("Connexion");
    } catch (error) {
      alert(error.message || "Erreur lors de la création du compte.");
    }
  }



  async function connecter(informations) {
    try {
      const data = await apiRequest("/login", {
        method: "POST",
        body: JSON.stringify({
          email: informations.email.trim().toLowerCase(),
          password: informations.motDePasse,
        }),
      });

      enregistrerToken(data.token);

      setUtilisateurConnecte({
        id: data.user.id,
        nom: data.user.name,
        email: data.user.email,
        role: data.user.role,
      });

      setPageActive("Accueil");
    } catch (error) {
      alert(error.message || "Erreur lors de la connexion.");
    }
  }



  async function deconnecter() {
    try {
      await apiRequest("/logout", {
        method: "POST",
      });
    } catch (error) {
      console.error("Erreur lors de la déconnexion :", error);
    } finally {
      supprimerToken();
      setToast(null);
      setUtilisateurConnecte(null);
      setPageAuth("Connexion");
      setPageActive("Accueil");
    }
  }


  // GESTION DES GESTIONNAIRES

async function ajouterAdministrateur(nouveauCompte) {
  if (!estAdministrateur) {
    alert("Accès non autorisé.");
    return;
  }

  if (!nouveauCompte.nom?.trim()) {
    alert("Le nom du gestionnaire est obligatoire.");
    return;
  }

  if (nouveauCompte.motDePasse.length < 8) {
    alert("Le mot de passe doit contenir au moins 8 caractères.");
    return;
  }

  try {
    await apiRequest("/register-manager", {
      method: "POST",
      body: JSON.stringify({
        name: nouveauCompte.nom.trim(),
        email: nouveauCompte.email.trim().toLowerCase(),
        password: nouveauCompte.motDePasse,
      }),
    });

    const result = await apiRequest("/managers");

    setGestionnaires(
      result.managers.map((manager) => ({
        ...manager,
        nom: manager.name,
      }))
    );

    alert("Le compte gestionnaire a été créé avec succès.");
  } catch (error) {
    alert(error.message);
  }
}

  async function modifierAdministrateur(id, donnees) {
    if (!estAdministrateur) {
      alert("Accès non autorisé.");
      return;
    }

    if (!donnees.nom?.trim()) {
      alert("Le nom du gestionnaire est obligatoire.");
      return;
    }

    try {
      await apiRequest(`/managers/${id}`, {
        method: "PUT",
        body: JSON.stringify({
          name: donnees.nom.trim(),
          email: donnees.email.trim().toLowerCase(),
          ...(donnees.motDePasse
            ? { password: donnees.motDePasse }
            : {}),
        }),
      });

      const data = await apiRequest("/managers");

      setGestionnaires(
        data.managers.map((manager) => ({
          ...manager,
          nom: manager.name,
        }))
      );

      alert("Les informations du gestionnaire ont été modifiées.");
    } catch (error) {
      alert(error.message);
    }
  }

  // Suppression sécurisée d'un gestionnaire :
  // - si des clients lui sont attribués, ils doivent être réattribués à un
  //   autre gestionnaire valide (destinationId) avant la suppression ;
  // - s'il n'existe aucun autre gestionnaire, la suppression est refusée ;
  // - les devis, factures, paiements et notifications ne sont jamais
  //   supprimés : ils restent rattachés aux clients (clientId).
  // Retourne true si le compte a été supprimé.
  async function supprimerAdministrateur(id, destinationId = null) {
    if (!estAdministrateur) {
      alert("Accès non autorisé.");
      return false;
    }

    try {
      await apiRequest(`/managers/${id}`, {
        method: "DELETE",
        body: JSON.stringify({
          destination_id: destinationId,
        }),
      });

      const data = await apiRequest("/managers");

      setGestionnaires(
        data.managers.map((manager) => ({
          ...manager,
          nom: manager.name,
        }))
      );

      alert("Le gestionnaire a été supprimé.");
      return true;
    } catch (error) {
      alert(error.message);
      return false;
    }
  }

  // MODIFICATION DU COMPTE PERSONNEL

  function modifierMonCompte(donnees) {
    
    if (!utilisateurConnecte) {
      alert("Vous devez être connecté pour modifier votre compte.");
      return false;
    }

    const compteActuel = comptes.find(
      (compte) => compte.id === utilisateurConnecte.id
    );

    if (!compteActuel) {
      alert("Votre compte est introuvable.");
      return false;
    }

    const emailNormalise = donnees.email.trim().toLowerCase();

    const emailExiste = comptes.some(
      (compte) =>
        compte.id !== utilisateurConnecte.id &&
        compte.email.toLowerCase() === emailNormalise
    );

    if (emailExiste) {
      alert("Cette adresse email est déjà utilisée par un autre compte.");
      return false;
    }

    const changementMotDePasse = Boolean(
      donnees.motDePasseActuel || donnees.nouveauMotDePasse
    );

    if (changementMotDePasse) {
      if (compteActuel.motDePasse !== donnees.motDePasseActuel) {
        alert("Votre mot de passe actuel est incorrect.");
        return false;
      }

      if (
        !donnees.nouveauMotDePasse ||
        donnees.nouveauMotDePasse.length < 6
      ) {
        alert("Le nouveau mot de passe doit contenir au moins 6 caractères.");
        return false;
      }
    }

    const compteMisAJour = {
      ...compteActuel,
      nom: donnees.nom.trim(),
      email: emailNormalise,
      ...(changementMotDePasse
        ? { motDePasse: donnees.nouveauMotDePasse }
        : {}),
    };

    setComptes((anciensComptes) =>
      anciensComptes.map((compte) =>
        compte.id === utilisateurConnecte.id
          ? compteMisAJour
          : compte
      )
    );

    setUtilisateurConnecte({
      id: compteMisAJour.id,
      nom: compteMisAJour.nom,
      email: compteMisAJour.email,
      role: compteMisAJour.role,
    });

    alert("Votre compte a été mis à jour avec succès.");
    return true;
  }

    // GESTION DES CLIENTS

  // L'Administrateur ne crée pas de clients : seul un Gestionnaire peut
  // en créer, et le client lui est automatiquement attribué.
  async function ajouterClient(client) {
    if (!estGestionnaire || !compteConnecte) {
      alert("Seul un gestionnaire peut ajouter un client.");
      return;
    }

    try {
      const response = await apiRequest("/clients", {
        method: "POST",
        body: JSON.stringify({
          nom: client.nom,
          prenom: client.prenom,
          entreprise: client.entreprise || null,
          email: client.email || null,
          telephone: client.telephone || null,
          adresse: client.adresse || null,
        }),
      });

      const nouveauClient = {
        ...response.data,
        gestionnaireId: response.data.user_id,
      };

      setClients((anciensClients) => [
        ...anciensClients,
        nouveauClient,
      ]);

      alert("Client ajouté avec succès.");
    } catch (error) {
      alert(error.message);
    }
  }

  async function attribuerClient(clientId, nouvelGestionnaireId) {
    if (!estAdministrateur) {
      alert("Accès non autorisé.");
      return;
    }

    const gestionnaireExiste = gestionnaires.some(
      (gestionnaire) =>
        Number(gestionnaire.id) === Number(nouvelGestionnaireId) &&
        gestionnaire.role === "gestionnaire"
    );

    if (!gestionnaireExiste) {
      alert("Gestionnaire introuvable.");
      return;
    }

    try {
      await apiRequest(`/clients/${clientId}`, {
        method: "PUT",
        body: JSON.stringify({
          user_id: Number(nouvelGestionnaireId),
        }),
      });

      setClients((anciensClients) =>
        anciensClients.map((client) =>
          Number(client.id) === Number(clientId)
            ? {
                ...client,
                gestionnaireId: Number(nouvelGestionnaireId),
              }
            : client
        )
      );

      alert("Le client a été transféré avec succès.");
    } catch (error) {
      alert(error.message);
    }
  }

  function modifierClient(id, donnees) {
    if (!estGestionnaire || !compteConnecte) {
      alert(
        "Seul un gestionnaire peut modifier les informations d'un client."
      );
      return;
    }

    const clientExiste = clients.some(
      (client) =>
        client.id === id &&
        client.gestionnaireId === compteConnecte.id
    );

    if (!clientExiste) {
      alert("Vous ne pouvez pas modifier ce client.");
      return;
    }

    setClients((anciensClients) =>
      anciensClients.map((client) =>
        client.id === id
          ? {
              ...client,
              ...donnees,
              id: client.id,
              gestionnaireId: client.gestionnaireId,
            }
          : client
      )
    );
  }

  async function supprimerClient(id) {
    if (!estGestionnaire || !compteConnecte) {
      alert("Seul un gestionnaire peut supprimer un client.");
      return;
    }

    const clientExiste = clients.some(
      (client) =>
        client.id === id &&
        client.gestionnaireId === compteConnecte.id
    );

    if (!clientExiste) {
      alert("Client introuvable ou non autorisé.");
      return;
    }

    const clientUtilise =
      devis.some((item) => item.clientId === id) ||
      factures.some((facture) => facture.clientId === id) ||
      paiements.some((paiement) => {
        const facture = factures.find(
          (item) => item.id === paiement.factureId
        );

        return facture?.clientId === id;
      });

    if (clientUtilise) {
      alert(
        "Impossible de supprimer ce client : il possède un devis, une facture ou un paiement associé."
      );
      return;
    }

    const confirmation = window.confirm(
      "Voulez-vous vraiment supprimer ce client ?"
    );

    if (!confirmation) return;

    try {
      await apiRequest(`/clients/${id}`, {
        method: "DELETE",
      });

      setClients((anciensClients) =>
        anciensClients.filter((client) => client.id !== id)
      );

      alert("Client supprimé avec succès.");
    } catch (error) {
      alert(error.message);
    }
  }

  // GESTION DES PRODUITS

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

  async function supprimerProduit(id) {
    if (!estAdministrateur) {
      alert("Seul l'Administrateur peut supprimer les produits.");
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

  // VÉRIFICATION DES DROITS COMMERCIAUX

  function autoriserModificationClient(clientId) {
    if (estAdministrateur) {
      alert(
        "L'Administrateur peut consulter les dossiers, mais ne peut pas modifier les opérations commerciales."
      );
      return false;
    }

    if (!estGestionnaire || !compteConnecte) {
      alert("Accès non autorisé.");
      return false;
    }

    const clientAutorise = clients.some(
      (client) =>
        client.id === clientId &&
        client.gestionnaireId === compteConnecte.id
    );

    if (!clientAutorise) {
      alert("Vous n'avez pas accès à ce client.");
      return false;
    }

    return true;
  }

  // GESTION DES FACTURES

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

    // CONVERSION D'UN DEVIS EN FACTURE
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


  // GESTION DES DEVIS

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

    // GESTION DES PAIEMENTS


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

    // AFFICHAGE DES PAGES

  function afficherPage() {
    switch (pageActive) {
      case "Accueil":
        return (
          <Accueil
            clients={clientsVisibles}
            factures={facturesVisibles}
            devis={devisVisibles}
            paiements={paiementsVisibles}
          />
        );

      case "Clients":
        return (
          <Clients
            clients={clientsVisibles}
            ajouterClient={ajouterClient}
            modifierClient={modifierClient}
            supprimerClient={supprimerClient}
            comptes={gestionnaires}
            utilisateur={utilisateurConnecte}
            attribuerClient={attribuerClient}
          />
        );

      case "Produits":
        return (
          <Produits
            produits={produits}
            utilisateur={utilisateurConnecte}
            ajouterProduit={ajouterProduit}
            modifierProduit={modifierProduit}
            supprimerProduit={supprimerProduit}
          />
        );

      case "Devis":
        return (
          <Devis
            devis={devisVisibles}
            clients={clientsVisibles}
            produits={produits}
            ajouterDevis={ajouterDevis}
            changerStatutDevis={changerStatutDevis}
            modifierDevis={modifierDevis}
            supprimerDevis={supprimerDevis}
            convertirDevisEnFacture={convertirDevisEnFacture}
            lectureSeule={estAdministrateur}
          />
        );

      case "Factures":
        return (
          <Factures
            factures={facturesVisibles}
            clients={clientsVisibles}
            produits={produits}
            ajouterFacture={ajouterFacture}
            modifierFacture={modifierFacture}
            changerStatutFacture={changerStatutFacture}
            lectureSeule={estAdministrateur}
          />
        );

      case "Paiements":
        return (
          <Paiements
            paiements={paiementsVisibles}
            factures={facturesVisibles}
            clients={clientsVisibles}
            ajouterPaiement={ajouterPaiement}
            modifierPaiement={modifierPaiement}
            supprimerPaiement={supprimerPaiement}
            lectureSeule={estAdministrateur}
          />
        );

      case "Relances":
        return (
          <Relances
            factures={facturesVisibles}
            clients={clientsVisibles}
            paiements={paiementsVisibles}
            lectureSeule={estAdministrateur}
            onAjouterRelance={ajouterRelance}
            onModifierRelance={modifierRelance}
            onSupprimerRelance={supprimerRelance}
            relances={relances}
          />
        );

      case "Administrateurs":
        if (!estAdministrateur) {
          return <h1>Accès non autorisé</h1>;
        }

      return (
        <Administrateurs
          gestionnaires={gestionnaires}
          clients={clients}
          ajouterAdministrateur={ajouterAdministrateur}
          modifierAdministrateur={modifierAdministrateur}
          supprimerAdministrateur={supprimerAdministrateur}
        />
      );

      case "MonCompte":
        return (
          <MonCompte
            utilisateur={utilisateurConnecte}
            modifierCompte={modifierMonCompte}
            retour={() => setPageActive("Accueil")}
          />
        );

      default:
        return <h1>{pageActive}</h1>;
    }
  }

  // CONNEXION ET INSCRIPTION

      if (verificationSession) {
      return (
        <div className="application">
          <main className="contenu">
            <p>Vérification de votre session...</p>
          </main>
        </div>
      );
    }

    if (!utilisateurConnecte) {
    return (
      <div className="application">
        <main className="contenu">
          {pageAuth === "Connexion" ? (
            <Connexion
              connecter={connecter}
              allerInscription={() =>
                setPageAuth("Inscription")
              }
              inscriptionDisponible={!administrateurExiste}
            />
          ) : (
            <Inscription
              inscrire={inscrire}
              allerConnexion={() =>
                setPageAuth("Connexion")
              }
            />
          )}
        </main>

        <footer className="pied-page">
          GestionPro — Application de suivi des factures et des devis
        </footer>
      </div>
    );
  }

    // APPLICATION PRINCIPALE

  return (
    <div className="application">
      {toast && (
        <div className="notification-toast" role="status">
          <span>{toast.message}</span>
          <button
            type="button"
            onClick={() => setToast(null)}
            aria-label="Fermer la notification"
          >
            ×
          </button>
        </div>
      )}

      <Menu
        pageActive={pageActive}
        changerPage={setPageActive}
        utilisateur={utilisateurConnecte}
        ouvrirMonCompte={() => setPageActive("MonCompte")}
        deconnecter={deconnecter}
        notifications={notificationsVisibles}
        nombreNotificationsNonLues={nombreNotificationsNonLues}
        marquerCommeLue={marquerCommeLue}
        marquerToutesCommeLues={marquerToutesCommeLues}
      />

      <main className="contenu">
        <div key={pageActive} className="page-transition">
          {afficherPage()}
        </div>
      </main>

      <footer className="pied-page">
        GestionPro — Application de suivi des factures et des devis
      </footer>
    </div>
  );
}

export default App;