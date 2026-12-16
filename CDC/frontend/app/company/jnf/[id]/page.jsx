"use client";

import { useEffect, useState, use } from "react";
import Link from "next/link";
import {
  Alert,
  Avatar,
  Box,
  Button,
  Card,
  CardContent,
  Chip,
  Grid2,
  LinearProgress,
  Paper,
  Stack,
  Typography,
  alpha,
} from "@mui/material";
import ArrowBackIcon from "@mui/icons-material/ArrowBack";
import WorkIcon from "@mui/icons-material/Work";
import { companyApi } from "@/lib/companyapi";
import { JnfPreview } from "@/components/forms/shared/formpreview";
import { statusColor } from "@/lib/statuscolors";

const getCurrencySymbol = (currency) => {
  switch (currency) {
    case "USD": return "$";
    case "EUR": return "€";
    case "GBP": return "£";
    default: return "₹";
  }
};

function SectionCard({ title, icon, children }) {
  return (
    <Card sx={{ mb: 2 }}>
      <Box sx={{ px: 2, py: 1.5, bgcolor: alpha("#1976d2", 0.05), borderBottom: "1px solid", borderColor: "divider" }}>
        <Stack direction="row" spacing={1} alignItems="center">
          {icon}
          <Typography variant="subtitle1" fontWeight={600}>{title}</Typography>
        </Stack>
      </Box>
      <CardContent>{children}</CardContent>
    </Card>
  );
}

function DataRow({ label, value }) {
  return (
    <Grid2 size={{ xs: 12, sm: 6, md: 4 }}>
      <Typography variant="caption" color="text.secondary" display="block">{label}</Typography>
      <Typography variant="body2" fontWeight={500}>{value || "-"}</Typography>
    </Grid2>
  );
}

export default function ViewJnfPage({ params }) {
  const { id } = use(params);
  const [jnf, setJnf] = useState(null);
  const [statusHistory, setStatusHistory] = useState([]);
  const [error, setError] = useState(null);
  const [success, setSuccess] = useState(null);
  const [loading, setLoading] = useState(true);
  const [requestingEditAccess, setRequestingEditAccess] = useState(false);

  useEffect(() => {
    const run = async () => {
      try {
        const response = await companyApi(
          `/company/jnfs/${id}`,
        );
        setJnf(response.jnf);
        setStatusHistory(response.status_history ?? []);
      } catch (e) {
        setError(e instanceof Error ? e.message : "Failed to load JNF.");
      } finally {
        setLoading(false);
      }
    };

    void run();
  }, [id]);

  const latestUnderReviewRemark = statusHistory.find(
    (entry) => entry.new_status === "under_review" && Boolean(entry.remarks?.trim()),
  )?.remarks;

  const reviewMessage = jnf?.admin_remarks?.trim() || latestUnderReviewRemark?.trim() || null;

  const requestEditAccess = async () => {
    if (!jnf) return;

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
      const response = await companyApi(`/company/jnfs/${jnf.id}/request-edit-access`, {
        method: "POST",
        body: JSON.stringify({ reason: trimmedReason }),
      });

      setJnf(response.jnf);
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
        <Typography textAlign="center" mt={2}>Loading JNF details...</Typography>
      </Box>
    );
  }

  // Parse form_data
  const formData = jnf?.form_data
    ? typeof jnf.form_data === "string"
      ? JSON.parse(jnf.form_data)
      : jnf.form_data
    : {};

  const symbol = getCurrencySymbol(formData.currency);
  const selectedBranches = (formData.eligibility ?? []).flatMap((p) =>
    p.branches.filter((b) => b.selected).map((b) => `${b.branch} (${p.programme})`)
  );
  const enabledSalaries = (formData.programmeSalaries ?? []).filter((s) => s.enabled);
  const enabledRounds = (formData.selectionRounds ?? []).filter((r) => r.enabled);
  const companyProfile = formData.companyProfile;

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
              src={jnf?.company?.logo_url || formData.companyProfile?.logoUrl || undefined}
              sx={{ width: 48, height: 48, bgcolor: "background.paper", color: "primary.main", border: 1, borderColor: "divider" }}
            >
              {!(jnf?.company?.logo_url || formData.companyProfile?.logoUrl) && <WorkIcon />}
            </Avatar>
            <Box>
              <Typography variant="h5" fontWeight={700}>
                {formData.jobTitle || jnf?.job_title || "JNF Details"}
              </Typography>
              <Typography variant="body2" color="text.secondary">
                Submitted {jnf?.created_at ? new Date(jnf.created_at).toLocaleDateString() : "-"}
              </Typography>
            </Box>
          </Stack>
          <Stack direction="row" spacing={1} alignItems="center">
            <Chip
              label={(jnf?.status ?? "").replace("_", " ").toUpperCase()}
              color={statusColor(jnf?.status ?? "")}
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
        {jnf?.status === "submitted" && (
          jnf.edit_access_requested_at ? (
            <Alert severity="info" sx={{ flex: 1 }}>
              Edit access request submitted on {new Date(jnf.edit_access_requested_at).toLocaleString()}.
              {jnf.edit_access_requested_reason ? ` Reason: ${jnf.edit_access_requested_reason}` : ""}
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
        {jnf?.status === "under_review" && reviewMessage && (
          <Alert severity="info" sx={{ flex: 1 }}>
            <strong>Admin Review Message:</strong> {reviewMessage}
          </Alert>
        )}
        {(jnf?.status === "draft" || jnf?.status === "under_review") && (
          <Button
            component={Link}
            href={`/company/jnf/${jnf?.id}/edit`}
            variant="contained"
          >
            Edit JNF
          </Button>
        )}
      </Stack>

      {/* Standardized Preview Layout */}
      <JnfPreview
        readOnly={true}
        companyLogoUrl={jnf?.company?.logo_url || formData.companyProfile?.logoUrl || null}
        companyProfile={{
          name: formData.companyProfile?.name || jnf?.company?.name || "",
          website: formData.companyProfile?.website || "",
          about: formData.companyProfile?.about || "",
          industry: formData.companyProfile?.industry || "",
          sector: formData.companyProfile?.sector || "",
          employeeCount: formData.companyProfile?.employeeCount || "",
          postalAddress: formData.companyProfile?.postalAddress || "",
          categoryOrgType: formData.companyProfile?.categoryOrgType || "",
          dateOfEstablishment: formData.companyProfile?.dateOfEstablishment || "",
          annualTurnover: formData.companyProfile?.annualTurnover || "",
          linkedinUrl: formData.companyProfile?.linkedinUrl || "",
          industrySectorTags: formData.companyProfile?.industrySectorTags || "",
          mncHqCountryCity: formData.companyProfile?.mncHqCountryCity || "",
          natureOfBusiness: formData.companyProfile?.natureOfBusiness || "",
          companyDescription: formData.companyProfile?.companyDescription || "",
        }}
        jobDetails={{
          title: formData.jobTitle || jnf?.job_title || "",
          designation: formData.jobDesignation || "",
          location: formData.jobLocation || jnf?.job_location || "",
          workMode: formData.workMode || "onsite",
          expectedHires: formData.expectedHires || jnf?.vacancies?.toString() || "",
          minimumHires: formData.minimumHires || "",
          joiningMonth: formData.joiningMonth || "",
          skills: formData.skills || [],
          description: formData.jobDescription || jnf?.job_description || "",
          registrationLink: formData.registrationLink || "",
          additionalInfo: formData.additionalInfo || "",
        }}
        eligibility={formData.eligibility || []}
        globalCgpa={formData.globalCgpa || "7.0"}
        globalBacklogs={formData.globalBacklogs ?? false}
        genderFilter={formData.genderFilter || "all"}
        slpRequirement={formData.slpRequirement || ""}
        graduatingBatch={formData.graduatingBatch || jnf?.graduating_batch || ""}
        salary={{
          currency: (formData.currency) || "INR",
          programmeSalaries: formData.programmeSalaries || [],
          components: {
            joiningBonus: formData.salaryComponents?.joiningBonus || "",
            retentionBonus: formData.salaryComponents?.retentionBonus || "",
            performanceBonus: formData.salaryComponents?.performanceBonus || "",
            esops: formData.salaryComponents?.esops || "",
            vestPeriod: formData.salaryComponents?.vestPeriod || "",
            relocationAllowance: formData.salaryComponents?.relocationAllowance || "",
            medicalAllowance: formData.salaryComponents?.medicalAllowance || "",
            deductions: formData.salaryComponents?.deductions || "",
            bondAmount: formData.salaryComponents?.bondAmount || "",
            bondDuration: formData.salaryComponents?.bondDuration || "",
            stocks: formData.salaryComponents?.stocks || "",
            ctcBreakup: formData.salaryComponents?.ctcBreakup || "",
          },
        }}
        selectionProcess={{
          rounds: formData.selectionRounds || [],
        }}
        declarations={formData.declarations || {
          aipc: false,
          shortlistCriteria: false,
          infoVerified: false,
          consentLogo: false,
          confirmAccuracy: false,
          resultsViaCdc: false,
        }}
        signatory={formData.signatory || {
          name: "",
          designation: "",
          date: "",
        }}
      />
    </Box>
  );
}
