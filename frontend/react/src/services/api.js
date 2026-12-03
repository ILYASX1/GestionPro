
const API_URL = process.env.REACT_APP_API_URL || "http://127.0.0.1:8000/api";

export async function apiRequest(endpoint, options = {}) {
  const token = localStorage.getItem("gestionpro_token");

  const headers = {
    Accept: "application/json",
    ...(options.body ? { "Content-Type": "application/json" } : {}),
    ...(token ? { Authorization: `Bearer ${token}` } : {}),
    ...options.headers,
  };

  const response = await fetch(`${API_URL}${endpoint}`, {
    ...options,
    headers,
  });

  const data = await response.json().catch(() => ({}));

  if (!response.ok) {
    const message =
      data.message ||
      (data.errors
        ? Object.values(data.errors).flat().join("\n")
        : "Une erreur est survenue.");

    throw new Error(message);
  }

  return data;
}

export function enregistrerToken(token) {
  localStorage.setItem("gestionpro_token", token);
}

export function supprimerToken() {
  localStorage.removeItem("gestionpro_token");
}
