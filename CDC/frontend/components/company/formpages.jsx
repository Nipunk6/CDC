"use client";

import { useEffect, useState, use } from "react";
import Link from "next/link";
import { useRouter } from "next/navigation";
import {
  Alert,
  Avatar,
  Box,
  Button,
  Chip,
  CircularProgress,
  LinearProgress,
  Paper,
  Stack,
  Typography,
} from "@mui/material";
import ArrowBackIcon from "@mui/icons-material/ArrowBack";
import SchoolIcon from "@mui/icons-material/School";
import WorkIcon from "@mui/icons-material/Work";
import { companyApi } from "@/lib/companyapi";
import InfFormPro from "@/components/forms/infformpro";
import JnfFormPro from "@/components/forms/jnfformpro";
import KindPreview from "@/components/forms/shared/kindpreview";
import { statusColor } from "@/lib/statuscolors";
import { formatDate, formatDateTime } from "@/lib/format";

/** What differs between a company's JNF and INF pages. */
const KINDS = {
  jnf: {
    form: JnfFormPro,
    icon: WorkIcon,
    color: "primary",
    titleKey: "jobTitle",
    titleField: "job_title",
    descriptionKey: "jobDescription",
    // After saving, a JNF goes back to the dashboard and an INF to its own page.
    afterSave: () => "/company",
    legacy: (form) => ({
      jobTitle: form?.job_title ?? "",
      jobDescription: form?.job_description ?? "",
      jobLocation: form?.job_location ?? "",
      expectedHires: form?.vacancies?.toString() ?? "",
    }),
  },
  inf: {
    form: InfFormPro,
    icon: SchoolIcon,
    color: "secondary",
    titleKey: "internshipTitle",
    titleField: "internship_title",
    descriptionKey: "internshipDescription",
    afterSave: (id) => `/company/inf/${id}`,
    legacy: (form) => ({
      internshipTitle: form?.internship_title ?? "",
      internshipDescription: form?.internship_description ?? "",
      internshipLocation: form?.internship_location ?? "",
      duration: form?.internship_duration_weeks?.toString() ?? "",
      expectedHires: form?.vacancies?.toString() ?? "",
    }),
  },
};

/** A company's own JNF or INF: kind is "jnf" or "inf". */
export function FormDetailsPage({ kind, params }) {
  const k = KINDS[kind];
  const label = kind.toUpperCase();
  const KindIcon = k.icon;
  const { id } = use(params);
  const [form, setForm] = useState(null);
  const [statusHistory, setStatusHistory] = useState([]);
  const [error, setError] = useState(null);
  const [success, setSuccess] = useState(null);
  const [loading, setLoading] = useState(true);
  const [requestingEditAccess, setRequestingEditAccess] = useState(false);

  useEffect(() => {
    const run = async () => {
      try {
        const response = await companyApi(
          `/company/${kind}s/${id}`,
        );
        setForm(response[kind]);
        setStatusHistory(response.status_history ?? []);
      } catch (e) {
        setError(e instanceof Error ? e.message : `Failed to load ${label}.`);
      } finally {
        setLoading(false);
      }
    };

    void run();
  }, [id, kind, label]);

  const latestUnderReviewRemark = statusHistory.find(
    (entry) => entry.new_status === "under_review" && Boolean(entry.remarks?.trim()),
  )?.remarks;

  const reviewMessage = form?.admin_remarks?.trim() || latestUnderReviewRemark?.trim() || null;

  const requestEditAccess = async () => {
    if (!form) return;

    const reason = window.prompt("Briefly explain why you need edit access again:");
    if (reason === null) return;

    const trimmedReason = reason.trim();
    if (!trimmedReason) {
      setError("Please provide a brief reason.");
      return;
    }

    setError(null);
    setSuccess(null);
    setRequestingEditAccess(true);

    try {
      const response = await companyApi(`/company/${kind}s/${form.id}/request-edit-access`, {
        method: "POST",
        body: JSON.stringify({ reason: trimmedReason }),
      });

      setForm(response[kind]);
      setSuccess("Edit access request submitted.");
    } catch (e) {
      setError(e instanceof Error ? e.message : "Failed to request edit access.");
    } finally {
      setRequestingEditAccess(false);
    }
  };

  if (loading) {
    return (
      <Box sx={{ py: 4 }}>
        <LinearProgress />
        <Typography textAlign="center" mt={2}>{`Loading ${label} details...`}</Typography>
      </Box>
    );
  }

  // Parse form_data
  const formData = form?.form_data
    ? typeof form.form_data === "string"
      ? JSON.parse(form.form_data)
      : form.form_data
    : {};


  return (
    <Box>
      {/* Header */}
      <Paper
        elevation={0}
        sx={{
          bgcolor: "transparent",
          p: 0,
          mb: 3,
          borderRadius: 2,
        }}
      >
        <Stack direction={{ xs: "column", md: "row" }} justifyContent="space-between" alignItems={{ md: "center" }} spacing={2}>
          <Stack direction="row" spacing={2} alignItems="center">
            <Avatar 
              src={form?.company?.logo_url || formData.companyProfile?.logoUrl || undefined}
              sx={{ width: 48, height: 48, bgcolor: "background.paper", color: `${k.color}.main`, border: 1, borderColor: "divider" }}
            >
              {!(form?.company?.logo_url || formData.companyProfile?.logoUrl) && <KindIcon />}
            </Avatar>
            <Box>
              <Typography variant="h5" fontWeight={700}>
                {formData[k.titleKey] || form?.[k.titleField] || `${label} Details`}
              </Typography>
              <Typography variant="body2" color="text.secondary">
                Submitted {formatDate(form?.created_at)}
              </Typography>
            </Box>
          </Stack>
          <Stack direction="row" spacing={1} alignItems="center">
            <Chip
              label={(form?.status ?? "").replace("_", " ").toUpperCase()}
              color={statusColor(form?.status ?? "")}
              sx={{ fontWeight: 600 }}
            />
            <Button
              variant="outlined"
              startIcon={<ArrowBackIcon />}
              component={Link}
              href="/company"
             
            >
              Back
            </Button>
          </Stack>
        </Stack>
      </Paper>

      {error && <Alert severity="error" sx={{ mb: 2 }}>{error}</Alert>}
      {success && <Alert severity="success" sx={{ mb: 2 }}>{success}</Alert>}

      {/* Action bar */}
      <Stack direction="row" spacing={2} sx={{ mb: 3 }}>
        {form?.status === "submitted" && (
          form.edit_access_requested_at ? (
            <Alert severity="info" sx={{ flex: 1 }}>
              Edit access request submitted on {formatDateTime(form.edit_access_requested_at)}.
              {form.edit_access_requested_reason ? ` Reason: ${form.edit_access_requested_reason}` : ""}
            </Alert>
          ) : (
            <Button
              variant="outlined"
              onClick={() => void requestEditAccess()}
              disabled={requestingEditAccess}
            >
              {requestingEditAccess ? "Requesting..." : "Request Edit Access"}
            </Button>
          )
        )}
        {form?.status === "under_review" && reviewMessage && (
          <Alert severity="info" sx={{ flex: 1 }}>
            <strong>Admin Review Message:</strong> {reviewMessage}
          </Alert>
        )}
        {(form?.status === "draft" || form?.status === "under_review") && (
          <Button
            component={Link}
            href={`/company/${kind}/${form?.id}/edit`}
            variant="contained"
          >
            {`Edit ${label}`}
          </Button>
        )}
      </Stack>

      {/* Standardized Preview Layout */}
      <KindPreview kind={kind} form={form} formData={formData} />
    </Box>
  );
}

/** A new JNF or INF. */
export function NewFormPage({ kind }) {
  const router = useRouter();
  const FormPro = KINDS[kind].form;

  return (
    <Box sx={{ maxWidth: 1200, mx: "auto" }}>
      <FormPro
        onSaved={(id) => router.push(KINDS[kind].afterSave(id))}
        onCancel={() => router.push("/company")}
      />
    </Box>
  );
}

// form_data may already be parsed by Laravel's cast or still be a string
function parseFormData(data) {
  if (!data) return null;
  if (typeof data === "string") {
    try {
      return JSON.parse(data);
    } catch {
      return null;
    }
  }
  return data;
}

/** Editing a draft or returned JNF or INF; any other status goes back to its page. */
export function EditFormPage({ kind, params }) {
  const k = KINDS[kind];
  const label = kind.toUpperCase();
  const FormPro = k.form;
  const { id } = use(params);
  const [form, setForm] = useState(null);
  const [error, setError] = useState(null);
  const [loading, setLoading] = useState(true);
  const router = useRouter();

  useEffect(() => {
    const run = async () => {
      try {
        const response = await companyApi(`/company/${kind}s/${id}`);
        setForm(response[kind]);
      } catch (e) {
        setError(e instanceof Error ? e.message : `Failed to load ${label}.`);
      } finally {
        setLoading(false);
      }
    };

    void run();
  }, [id, kind, label]);

  useEffect(() => {
    if (form && form.status !== "draft" && form.status !== "under_review") {
      router.replace(`/company/${kind}/${id}`);
    }
  }, [form, router, id, kind]);

  if (loading) {
    return (
      <Box display="flex" justifyContent="center" alignItems="center" minHeight={400}>
        <CircularProgress />
      </Box>
    );
  }

  if (form && form.status !== "draft" && form.status !== "under_review") {
    return (
      <Box sx={{ maxWidth: 1200, mx: "auto" }}>
        <Alert severity="info">{`This ${label} cannot be edited in its current status.`}</Alert>
      </Box>
    );
  }

  // Use form_data when it has a title and description, otherwise the legacy columns.
  const parsedFormData = parseFormData(form?.form_data);
  const parsed = parsedFormData && typeof parsedFormData === "object" ? parsedFormData : null;
  const hasParsedFormData =
    parsed !== null &&
    typeof parsed[k.titleKey] === "string" && parsed[k.titleKey].trim() !== "" &&
    typeof parsed[k.descriptionKey] === "string" && parsed[k.descriptionKey].trim() !== "";

  const initialData = hasParsedFormData
    ? { ...parsedFormData, id: form?.id }
    : { id: form?.id, ...k.legacy(form) };

  return (
    <Box sx={{ maxWidth: 1200, mx: "auto" }}>
      {error && <Alert severity="error" sx={{ mb: 2 }}>{error}</Alert>}
      {form && (
        <FormPro
          initialData={initialData}
          onSaved={(savedId) => router.push(k.afterSave(savedId))}
          onCancel={() => router.push("/company")}
        />
      )}
    </Box>
  );
}
