import { apiRequest } from "../services/api";

function useGestionnaires({ estAdministrateur, setGestionnaires }) {
  // AJOUTER UN GESTIONNAIRE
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

// MODIFIER UN GESTIONNAIRE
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

// SUPPRIMER UN GESTIONNAIRE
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

  return {
    ajouterAdministrateur,
    modifierAdministrateur,
    supprimerAdministrateur,
  };
}

export default useGestionnaires;