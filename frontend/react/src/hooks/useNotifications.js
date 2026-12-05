
import { useEffect, useRef } from "react";
import { apiRequest } from "../services/api";

function useNotifications({
  factures,
  paiements,
  setNotifications,
  toast,
  setToast,
}) {
  // ÉVITER LES RAPPELS AUTOMATIQUES EN DOUBLE
  const notificationsAutomatiquesRef = useRef(new Set());

  // AFFICHER UN TOAST
  function afficherToast(message) {
    setToast({ id: Date.now(), message });
  }

  // MASQUER AUTOMATIQUEMENT LE TOAST
 useEffect(() => {
  if (!toast) return;

  const minuteur = setTimeout(() => {
    setToast(null);
  }, 3500);

  return () => clearTimeout(minuteur);
}, [toast, setToast]);



  // AJOUTER UNE NOTIFICATION
  function ajouterNotification(titre, message, clientId = null) {
    afficherToast(message);
  }

  // RAPPELS AUTOMATIQUES DES ÉCHÉANCES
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
  }, [factures, paiements, setNotifications]);

  // MARQUER UNE NOTIFICATION COMME LUE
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

  // MARQUER TOUTES LES NOTIFICATIONS COMME LUES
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

  return {
    afficherToast,
    ajouterNotification,
    marquerCommeLue,
    marquerToutesCommeLues,
  };
}

export default useNotifications;
