import { getSession } from "next-auth/react";
import { signOutOnUnauthorized } from "@/lib/signoutonunauthorized";
import { apiError } from "@/lib/apierror";

const apiBase = process.env.NEXT_PUBLIC_API_URL ?? "http://localhost:8000/api";

export async function adminApi(path, init) {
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
    signOutOnUnauthorized(response.status, "/auth/login/admin");
    const payload = (await response.json().catch(() => ({})));
    throw apiError(response.status, payload, "Request failed.");
  }

  return (await response.json());
}

export async function adminDownload(path, fallbackFileName) {
  const session = await getSession();
  const token = session?.accessToken;

  if (!token) {
    throw new Error("Not authenticated.");
  }

  const response = await fetch(`${apiBase}${path}`, {
    method: "GET",
    headers: {
      Accept: "text/csv,application/octet-stream,*/*",
      Authorization: `Bearer ${token}`,
    },
  });

  if (!response.ok) {
    signOutOnUnauthorized(response.status, "/auth/login/admin");
    const payload = (await response.json().catch(() => ({})));
    throw apiError(response.status, payload, "Download failed.");
  }

  const blob = await response.blob();
  const contentDisposition = response.headers.get("content-disposition") ?? "";
  const fileNameMatch = /filename\*=UTF-8''([^;]+)|filename="?([^";]+)"?/i.exec(contentDisposition);
  const fileNameFromHeader = decodeURIComponent(fileNameMatch?.[1] ?? fileNameMatch?.[2] ?? "");
  const fileName = fileNameFromHeader || fallbackFileName;

  const downloadUrl = window.URL.createObjectURL(blob);
  const anchor = document.createElement("a");
  anchor.href = downloadUrl;
  anchor.download = fileName;
  document.body.appendChild(anchor);
  anchor.click();
  anchor.remove();
  window.URL.revokeObjectURL(downloadUrl);
}
