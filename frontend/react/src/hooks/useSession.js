
import { useEffect } from "react";

import {
  apiRequest,
  enregistrerToken,
  supprimerToken,
} from "../services/api";

function useSession({
  setUtilisateurConnecte,
  setVerificationSession,
  setPageAuth,
  setPageActive,
  setToast,
}) {
  // RESTAURATION DE LA SESSION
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
  }, [setUtilisateurConnecte, setVerificationSession]);

  // INSCRIPTION ADMINISTRATEUR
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

  // CONNEXION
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

  // DECONNEXION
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

  // MODIFICATION DU COMPTE PERSONNEL
  async function modifierMonCompte(donnees, utilisateurConnecte) {
    if (!utilisateurConnecte) {
      alert("Vous devez être connecté pour modifier votre compte.");
      return false;
    }

    try {
      const response = await apiRequest("/user/profile", {
        method: "PUT",
        body: JSON.stringify({
          name: donnees.nom.trim(),
          email: donnees.email.trim().toLowerCase(),
          ...(donnees.nouveauMotDePasse
            ? {
                current_password: donnees.motDePasseActuel,
                password: donnees.nouveauMotDePasse,
              }
            : {}),
        }),
      });

      const user = response.user;

      setUtilisateurConnecte({
        id: user.id,
        nom: user.name,
        email: user.email,
        role: user.role,
      });

      alert(response.message);
      return true;
    } catch (error) {
      alert(error.message);
      return false;
    }
  }

  return {
    inscrire,
    connecter,
    deconnecter,
    modifierMonCompte,
  };
}

export default useSession;
