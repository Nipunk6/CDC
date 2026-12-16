import { getSession } from "next-auth/react";
import { signOutOnUnauthorized } from "@/lib/signoutonunauthorized";

const apiBase = process.env.NEXT_PUBLIC_API_URL ?? "http://localhost:8000/api";

export async function companyApi(path, init) {
  const session = await getSession();
  const token = session?.accessToken;

  if (!token) {
    throw new Error("Not authenticated.");
  }

  const response = await fetch(`${apiBase}${path}`, {
    ...init,
    headers: {
      "Content-Type": "application/json",
      Accept: "application/json",
      Authorization: `Bearer ${token}`,
      ...(init?.headers ?? {}),
    },
  });

  if (!response.ok) {
    signOutOnUnauthorized(response.status, "/auth/login/recruiter");
    const payload = (await response.json().catch(() => ({})));
    throw new Error(payload.message ?? "Request failed.");
  }

  return (await response.json());
}

export async function companyFileUpload(file) {
  const session = await getSession();
  const token = session?.accessToken;

  if (!token) {
    throw new Error("Not authenticated.");
  }

  const formData = new FormData();
  formData.append("file", file);

  const response = await fetch(`${apiBase}/company/uploads`, {
    method: "POST",
    headers: {
      Accept: "application/json",
      Authorization: `Bearer ${token}`,
    },
    body: formData,
  });

  if (!response.ok) {
    signOutOnUnauthorized(response.status, "/auth/login/recruiter");
    const payload = (await response.json().catch(() => ({})));
    throw new Error(payload.message ?? "Upload failed.");
  }

  return (await response.json());
}

export async function companyLogoUpload(
  file
) {
  const session = await getSession();
  const token = session?.accessToken;

  if (!token) {
    throw new Error("Not authenticated.");
  }

  const formData = new FormData();
  formData.append("company_logo", file);

  const response = await fetch(`${apiBase}/company/profile/logo`, {
    method: "POST",
    headers: {
      Accept: "application/json",
      Authorization: `Bearer ${token}`,
    },
    body: formData,
  });

  if (!response.ok) {
    signOutOnUnauthorized(response.status, "/auth/login/recruiter");
    const payload = (await response.json().catch(() => ({})));
    throw new Error(payload.message ?? "Logo upload failed.");
  }

  return (await response.json());
}
