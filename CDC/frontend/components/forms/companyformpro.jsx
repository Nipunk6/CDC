"use client";

import { useCallback, useEffect, useMemo, useState } from "react";
import { useRouter } from "next/navigation";
import {
  Alert,
  Box,
  Button,
  CircularProgress,
  FormControl,
  FormControlLabel,
  InputLabel,
  MenuItem,
  Paper,
  Select,
  Snackbar,
  Stack,
  Tab,
  Tabs,
  TextField,
  Typography,
  alpha,
  Radio,
  RadioGroup,
  Dialog,
  DialogActions,
  DialogContent,
  DialogContentText,
  DialogTitle,
  Chip,
} from "@mui/material";
import WorkIcon from "@mui/icons-material/Work";
import BusinessIcon from "@mui/icons-material/Business";
import SchoolIcon from "@mui/icons-material/School";
import PaidIcon from "@mui/icons-material/Paid";
import AssignmentIcon from "@mui/icons-material/Assignment";
import DescriptionIcon from "@mui/icons-material/Description";
import CheckCircleIcon from "@mui/icons-material/CheckCircle";
import SaveIcon from "@mui/icons-material/Save";
import SendIcon from "@mui/icons-material/Send";
import WarningAmberIcon from "@mui/icons-material/WarningAmber";

import {
  FormSection,
  SkillsTagInput,
  EligibilityGrid,
  eligibilityNumbersValid,
  isValidPercent,
  SelectionProcessBuilder,
  SalaryGrid,
  StipendGrid,
  DeclarationChecklist,
  JnfPreview,
  InfPreview,
  defaultProgrammes,
  defaultRounds,
  defaultProgrammeSalaries,
  defaultSalaryComponents,
  defaultProgrammeStipends,
  mergeCustomBranchesIntoProgrammes,
  RichTextEditor,
} from "./shared";
import { companyApi } from "@/lib/companyapi";
import SectorAutocomplete from "./shared/sectorautocomplete";
import GraduatingBatchDialog from "./shared/graduatingbatchdialog";

/**
 * @typedef {Object} JnfFormData
 * @property {Object} companyProfile - Company Profile
 * @property {string} companyProfile.name
 * @property {string} companyProfile.website
 * @property {string} companyProfile.sector
 * @property {string} companyProfile.employeeCount
 * @property {string} companyProfile.postalAddress
 * @property {string} companyProfile.categoryOrgType
 * @property {string} companyProfile.dateOfEstablishment
 * @property {string} companyProfile.annualTurnover
 * @property {string} companyProfile.linkedinUrl
 * @property {string} companyProfile.industrySectorTags
 * @property {string} companyProfile.mncHqCountryCity
 * @property {string} companyProfile.natureOfBusiness
 * @property {string} companyProfile.companyDescription
 * @property {string | null} [companyProfile.logoUrl]
 * @property {string} jobTitle - Job Details
 * @property {string} jobDesignation
 * @property {string} jobLocation
 * @property {"onsite" | "remote" | "hybrid"} workMode
 * @property {string} expectedHires
 * @property {string} minimumHires
 * @property {string} joiningMonth
 * @property {string[]} skills
 * @property {string} jobDescription
 * @property {string} additionalInfo
 * @property {string} registrationLink
 * @property {ProgrammeEligibility[]} eligibility - Eligibility
 * @property {string} globalCgpa
 * @property {boolean} globalBacklogs
 * @property {"all" | "male" | "female"} genderFilter
 * @property {string} slpRequirement
 * @property {string} minTenthPercent
 * @property {string} minTwelfthPercent
 * @property {string} graduatingBatch
 * @property {Currency} currency - Salary
 * @property {boolean} salarySameForAll
 * @property {ProgrammeSalary[]} programmeSalaries
 * @property {SalaryComponents} salaryComponents
 * @property {SelectionRound[]} selectionRounds - Selection Process
 * @property {Object} declarations - Declaration
 * @property {boolean} declarations.aipc
 * @property {boolean} declarations.shortlistCriteria
 * @property {boolean} declarations.infoVerified
 * @property {boolean} declarations.consentLogo
 * @property {boolean} declarations.confirmAccuracy
 * @property {boolean} declarations.resultsViaCdc
 * @property {Object} signatory
 * @property {string} signatory.name
 * @property {string} signatory.designation
 * @property {string} signatory.date
 */

const jnfInitialFormData = {
  companyProfile: {
    name: "",
    website: "",
    sector: "",
    employeeCount: "",
    postalAddress: "",
    categoryOrgType: "",
    dateOfEstablishment: "",
    annualTurnover: "",
    linkedinUrl: "",
    industrySectorTags: "",
    mncHqCountryCity: "",
    natureOfBusiness: "",
    companyDescription: "",
    logoUrl: null,
  },
  jobTitle: "",
  jobDesignation: "",
  jobLocation: "",
  workMode: "onsite",
  expectedHires: "",
  minimumHires: "",
  joiningMonth: "",
  skills: [],
  jobDescription: "",
  additionalInfo: "",
  registrationLink: "",
  eligibility: defaultProgrammes,
  globalCgpa: "7.0",
  globalBacklogs: false,
  genderFilter: "all",
  slpRequirement: "",
  minTenthPercent: "",
  minTwelfthPercent: "",
  graduatingBatch: "",
  currency: "INR",
  salarySameForAll: false,
  programmeSalaries: defaultProgrammeSalaries,
  salaryComponents: defaultSalaryComponents,
  selectionRounds: defaultRounds,
  declarations: {
    aipc: false,
    shortlistCriteria: false,
    infoVerified: false,
    consentLogo: false,
    confirmAccuracy: false,
    resultsViaCdc: false,
  },
  signatory: {
    name: "",
    designation: "",
    date: new Date().toISOString().split("T")[0],
  },
};

/**
 * @typedef {Object} InfFormData
 * @property {Object} companyProfile - Company Profile
 * @property {string} companyProfile.name
 * @property {string} companyProfile.website
 * @property {string} companyProfile.sector
 * @property {string} companyProfile.employeeCount
 * @property {string} companyProfile.postalAddress
 * @property {string} companyProfile.categoryOrgType
 * @property {string} companyProfile.dateOfEstablishment
 * @property {string} companyProfile.annualTurnover
 * @property {string} companyProfile.linkedinUrl
 * @property {string} companyProfile.industrySectorTags
 * @property {string} companyProfile.mncHqCountryCity
 * @property {string} companyProfile.natureOfBusiness
 * @property {string} companyProfile.companyDescription
 * @property {string | null} [companyProfile.logoUrl]
 * @property {string} internshipTitle - Internship Details
 * @property {string} internshipDesignation
 * @property {string} internshipLocation
 * @property {"onsite" | "remote" | "hybrid"} workMode
 * @property {string} expectedHires
 * @property {string} minimumHires
 * @property {string} duration
 * @property {string} joiningMonth
 * @property {string[]} skills
 * @property {string} internshipDescription
 * @property {string} additionalInfo
 * @property {string} registrationLink
 * @property {ProgrammeEligibility[]} eligibility - Eligibility
 * @property {string} globalCgpa
 * @property {boolean} globalBacklogs
 * @property {"all" | "male" | "female"} genderFilter
 * @property {string} slpRequirement
 * @property {string} minTenthPercent
 * @property {string} minTwelfthPercent
 * @property {string} graduatingBatch
 * @property {Currency} currency - Stipend
 * @property {boolean} stipendSameForAll
 * @property {ProgrammeStipend[]} programmeStipends
 * @property {boolean} ppoProvision
 * @property {string} ppoCtc
 * @property {SelectionRound[]} selectionRounds - Selection Process
 * @property {Object} declarations - Declaration
 * @property {boolean} declarations.aipc
 * @property {boolean} declarations.shortlistCriteria
 * @property {boolean} declarations.infoVerified
 * @property {boolean} declarations.consentLogo
 * @property {boolean} declarations.confirmAccuracy
 * @property {boolean} declarations.resultsViaCdc
 * @property {Object} signatory
 * @property {string} signatory.name
 * @property {string} signatory.designation
 * @property {string} signatory.date
 */

const infInitialFormData = {
  companyProfile: {
    name: "",
    website: "",
    sector: "",
    employeeCount: "",
    postalAddress: "",
    categoryOrgType: "",
    dateOfEstablishment: "",
    annualTurnover: "",
    linkedinUrl: "",
    industrySectorTags: "",
    mncHqCountryCity: "",
    natureOfBusiness: "",
    companyDescription: "",
    logoUrl: null,
  },
  internshipTitle: "",
  internshipDesignation: "",
  internshipLocation: "",
  workMode: "onsite",
  expectedHires: "",
  minimumHires: "",
  duration: "",
  joiningMonth: "",
  skills: [],
  internshipDescription: "",
  additionalInfo: "",
  registrationLink: "",
  eligibility: defaultProgrammes,
  globalCgpa: "7.0",
  globalBacklogs: false,
  genderFilter: "all",
  slpRequirement: "",
  minTenthPercent: "",
  minTwelfthPercent: "",
  graduatingBatch: "",
  currency: "INR",
  stipendSameForAll: false,
  programmeStipends: defaultProgrammeStipends,
  ppoProvision: false,
  ppoCtc: "",
  selectionRounds: defaultRounds,
  declarations: {
    aipc: false,
    shortlistCriteria: false,
    infoVerified: false,
    consentLogo: false,
    confirmAccuracy: false,
    resultsViaCdc: false,
  },
  signatory: {
    name: "",
    designation: "",
    date: new Date().toISOString().split("T")[0],
  },
};

const tabsFor = (k) => [
  { label: "Company Profile", icon: <BusinessIcon /> },
  { label: k.text.detailsTab, icon: <WorkIcon /> },
  { label: "Eligibility", icon: <SchoolIcon /> },
  { label: k.text.payTab, icon: <PaidIcon /> },
  { label: "Selection", icon: <AssignmentIcon /> },
  { label: "Declaration", icon: <DescriptionIcon /> },
  { label: "Preview & Submit", icon: <CheckCircleIcon /> },
];

const toSafeString = (value) => {
  if (typeof value === "string") {
    return value;
  }

  if (typeof value === "number" || typeof value === "boolean") {
    return String(value);
  }

  return "";
};

const hasContent = (html) => {
  if (!html) return false;
  return html.replace(/<[^>]*>/g, '').trim().length > 0;
};

/** What differs between the JNF and INF wizards: keys, API columns, pay fields, wording and colours. */
const KINDS = {
  jnf: {
    initial: jnfInitialFormData,
    keys: { title: "jobTitle", description: "jobDescription", location: "jobLocation", designation: "jobDesignation" },
    columns: { title: "job_title", description: "job_description", location: "job_location" },
    location: (value) => toSafeString(value),
    hasPay: (formData) => formData.programmeSalaries.some((s) => s.ctcAnnual),
    payPayload: (formData) => ({
      ctc_min: formData.programmeSalaries.find((s) => s.ctcAnnual)?.ctcAnnual || null,
      ctc_max: formData.programmeSalaries.find((s) => s.ctcAnnual)?.ctcAnnual || null,
    }),
    accent: "#1976d2",
    nextColor: "primary",
    // The second number field next to the expected hires.
    extraNumber: { key: "minimumHires", label: "Minimum Hires", placeholder: "e.g., 5", helperText: "Guaranteed minimum hires" },
    text: {
      emoji: "💼",
      name: "Job Notification Form",
      detailsTab: "Job Details",
      payTab: "Compensation",
      basicTitle: "Basic Job Information",
      titleLabel: "Job Title / Profile Name",
      titlePlaceholder: "e.g., Software Development Engineer",
      designationLabel: "Job Designation (Formal)",
      designationPlaceholder: "e.g., SDE-1, Associate Engineer",
      designationHelper: "Official designation in offer letter",
      locationPlaceholder: "e.g., Bangalore, Mumbai, Hybrid",
      hiresLabel: "Expected Hires",
      hiresHelper: "Estimated number of hires",
      monthLabel: "Tentative Joining Month",
      descriptionTitle: "Job Description & Requirements",
      descriptionLabel: "Job Description",
      descriptionPlaceholder: "Describe the role, responsibilities, and expectations...",
      additionalPlaceholder: "Any other relevant details about the role...",
      additionalHelper: "Optional - Max 1000 characters",
      registrationHelper: "If students need to register on your portal",
      payTitle: "Compensation & Salary Details",
      paySubtitle: "Provide CTC breakdown for each programme level",
      selectionSubtitle: "Configure your hiring process - tests, interviews, and stages",
    },
  },
  inf: {
    initial: infInitialFormData,
    keys: { title: "internshipTitle", description: "internshipDescription", location: "internshipLocation", designation: "internshipDesignation" },
    columns: { title: "internship_title", description: "internship_description", location: "internship_location" },
    location: (value) => value,
    hasPay: (formData) => formData.programmeStipends.some((s) => s.baseStipend),
    payPayload: (formData) => ({
      stipend: formData.programmeStipends.find((s) => s.baseStipend)?.baseStipend
        ? parseInt(formData.programmeStipends.find((s) => s.baseStipend).baseStipend)
        : null,
      internship_duration_weeks: formData.duration ? parseInt(formData.duration) : null,
    }),
    accent: "#ff6f00",
    nextColor: "secondary",
    extraNumber: { key: "duration", label: "Internship Duration (weeks)", placeholder: "e.g., 8", helperText: "Duration in weeks" },
    text: {
      emoji: "🎓",
      name: "Internship Notification Form",
      detailsTab: "Internship Details",
      payTab: "Stipend",
      basicTitle: "Basic Internship Information",
      titleLabel: "Internship Title / Profile Name",
      titlePlaceholder: "e.g., Software Development Intern",
      designationLabel: "Designation (Formal)",
      designationPlaceholder: "e.g., Summer Intern, Research Intern",
      designationHelper: undefined,
      locationPlaceholder: "e.g., Bangalore, Mumbai, Remote",
      hiresLabel: "Expected Interns",
      hiresHelper: undefined,
      monthLabel: "Tentative Start Month",
      descriptionTitle: "Internship Description & Requirements",
      descriptionLabel: "Internship Description",
      descriptionPlaceholder: "Describe the internship role, projects, learning opportunities...",
      additionalPlaceholder: "Any other relevant details about the internship...",
      additionalHelper: undefined,
      registrationHelper: undefined,
      payTitle: "Stipend Details",
      paySubtitle: "Provide stipend breakdown and PPO information",
      selectionSubtitle: "Configure your selection process - tests, interviews, and stages",
    },
  },
};

/**
 * @typedef {Object} CompanyFormProProps
 * @property {"jnf" | "inf"} kind
 * @property {Partial<JnfFormData> | Partial<InfFormData> & { id?: number }} [initialData]
 * @property {(id: number) => void} [onSaved]
 * @property {() => void} [onCancel]
 * @property {<T>(path: string, init?: RequestInit) => Promise<T>} [api] - Admin "Add New Job" (S6.1) reuses the wizard with adminApi and /admin/form-builder/{company}.
 * @property {string} [apiPrefix]
 * @property {string} [presetBatch] - Admin "Add New Job" from inside a placement that covers a single passout batch: that batch is filled in and the batch question is skipped. Ignored when the form already has a batch.
 */

/** The company JNF / INF wizard (also used by the admin "Add New Job"). */
export default function CompanyFormPro({ kind, initialData, onSaved, onCancel, api = companyApi, apiPrefix = "/company", presetBatch }) {
  const k = KINDS[kind];
  const label = kind.toUpperCase();
  const Preview = kind === "jnf" ? JnfPreview : InfPreview;
  const router = useRouter();
  const [activeTab, setActiveTab] = useState(0);
  const [formData, setFormData] = useState(() => {
    const data = {
      ...k.initial,
      ...initialData,
    };
    if (data[k.keys.title] === `Untitled ${label} Draft`) {
      data[k.keys.title] = "";
    }
    if (data[k.keys.description] === "Draft in progress." || !hasContent(data[k.keys.description])) {
      data[k.keys.description] = "";
    }
    data.signatory.date = new Date().toLocaleDateString('en-CA');
    if (presetBatch && !data.graduatingBatch) {
      data.graduatingBatch = presetBatch;
      data.eligibility = data.eligibility.map((prog) => ({ ...prog, graduatingBatch: presetBatch, graduatingBatches: [presetBatch] }));
    }
    return data;
  });
  const [draftId, setDraftId] = useState(initialData?.id);
  const [saving, setSaving] = useState(false);
  const [submitting, setSubmitting] = useState(false);
  const [submitted, setSubmitted] = useState(false);
  const [error, setError] = useState(null);
  const [snackbar, setSnackbar] = useState({
    open: false,
    message: "",
    severity: "info",
  });
  const [showBatchDialog, setShowBatchDialog] = useState(() => !initialData?.graduatingBatch && !presetBatch);
  const [showLockWarning, setShowLockWarning] = useState(() => !!initialData?.graduatingBatch);

  const handleCancel = () => {
    if (onCancel) {
      onCancel();
    } else {
      router.push("/company");
    }
  };

  const saveDraftInstantly = async (updatedFormData) => {
    setSaving(true);
    try {
      const normalizedTitle = updatedFormData[k.keys.title].trim();
      const normalizedDescription = hasContent(updatedFormData[k.keys.description]) ? updatedFormData[k.keys.description].trim() : "";

      const payload = {
        id: draftId,
        [k.columns.title]: normalizedTitle || `Untitled ${label} Draft`,
        [k.columns.description]: normalizedDescription || "Draft in progress.",
        [k.columns.location]: k.location(updatedFormData[k.keys.location]),
        form_data: JSON.stringify(updatedFormData),
        status: "draft",
      };

      const response = await api(
        `${apiPrefix}/${kind}s/autosave`,
        { method: "POST", body: JSON.stringify(payload) }
      );
      setDraftId(response[kind].id);
      setSnackbar({ open: true, message: "Draft saved", severity: "info" });
    } catch (e) {
      console.error("Auto-save failed:", e);
      const message = e instanceof Error ? e.message : "Unable to save draft.";
      if (message.includes("cannot be edited in its current status")) {
        return;
      }
      setError(message);
      setSnackbar({ open: true, message, severity: "error" });
    } finally {
      setSaving(false);
    }
  };

  const handleBatchConfirm = (batch) => {
    const updatedEligibility = formData.eligibility.map((prog) => ({
      ...prog,
      graduatingBatch: batch,
      graduatingBatches: [batch],
    }));
    const newFormData = {
      ...formData,
      graduatingBatch: batch,
      eligibility: updatedEligibility,
    };
    setFormData(newFormData);
    setShowBatchDialog(false);
    void saveDraftInstantly(newFormData);
  };
  useEffect(() => {
    const fetchCompanyProfile = async () => {
      try {
        const response = await api(`${apiPrefix}/profile`);

        setFormData((prev) => {
          return {
            ...prev,
            companyProfile: {
              name: prev.companyProfile.name || response.company.name || "",
              website: prev.companyProfile.website || response.company.website || "",
              sector: prev.companyProfile.sector || response.company.sector || "",
              employeeCount:
                prev.companyProfile.employeeCount ||
                (response.company.employee_count !== null
                  ? String(response.company.employee_count)
                  : ""),
              postalAddress: prev.companyProfile.postalAddress || response.company.postal_address || "",
              categoryOrgType: prev.companyProfile.categoryOrgType || response.company.category_org_type || "",
              dateOfEstablishment:
                prev.companyProfile.dateOfEstablishment ||
                (response.company.date_of_establishment
                  ? response.company.date_of_establishment.split("T")[0]
                  : ""),
              annualTurnover: prev.companyProfile.annualTurnover || response.company.annual_turnover || "",
              linkedinUrl: prev.companyProfile.linkedinUrl || response.company.linkedin_url || "",
              industrySectorTags:
                prev.companyProfile.industrySectorTags ||
                response.company.industry_sector_tags?.join(", ") ||
                "",
              mncHqCountryCity: prev.companyProfile.mncHqCountryCity || response.company.mnc_hq_country_city || "",
              natureOfBusiness: prev.companyProfile.natureOfBusiness || response.company.nature_of_business || "",
              companyDescription: prev.companyProfile.companyDescription || response.company.company_description || "",
              logoUrl: prev.companyProfile.logoUrl || response.company.logo_url || null,
            },
            signatory: {
              name: prev.signatory.name || "",
              designation: prev.signatory.designation || "",
              date: prev.signatory.date || new Date().toLocaleDateString('en-CA'),
            },
          };
        });
      } catch (e) {
        console.error(`Failed to load company profile for ${label}:`, e);
      }
    };

    fetchCompanyProfile();
  }, [api, apiPrefix, label]);

  // Auto-save debounce
  const autoSave = useCallback(async () => {
    if (submitting || submitted || !formData.graduatingBatch) {
      return;
    }

    setSaving(true);
    try {
      const normalizedTitle = formData[k.keys.title].trim();
      const normalizedDescription = hasContent(formData[k.keys.description]) ? formData[k.keys.description].trim() : "";

      const payload = {
        id: draftId,
        [k.columns.title]: normalizedTitle || `Untitled ${label} Draft`,
        [k.columns.description]: normalizedDescription || "Draft in progress.",
        [k.columns.location]: k.location(formData[k.keys.location]),
        form_data: JSON.stringify(formData),
        status: "draft",
      };

      const response = await api(
        `${apiPrefix}/${kind}s/autosave`,
        { method: "POST", body: JSON.stringify(payload) }
      );
      setDraftId(response[kind].id);
      setSnackbar({ open: true, message: "Draft saved", severity: "info" });
    } catch (e) {
      console.error("Auto-save failed:", e);
      const message = e instanceof Error ? e.message : "Unable to save draft.";
      if (message.includes("cannot be edited in its current status")) {
        return;
      }
      setError(message);
      setSnackbar({ open: true, message, severity: "error" });
    } finally {
      setSaving(false);
    }
  }, [formData, draftId, submitting, submitted, api, apiPrefix, k, kind, label]);

  // Debounced auto-save
  useEffect(() => {
    if (submitting || submitted || !formData.graduatingBatch) {
      return;
    }

    const timer = setTimeout(autoSave, 3000);
    return () => clearTimeout(timer);
  }, [formData, autoSave, submitting, submitted]);

  useEffect(() => {
    const fetchCustomBranches = async () => {
      try {
        const response = await api("/programme-branches");

        setFormData((prev) => ({
          ...prev,
          eligibility: mergeCustomBranchesIntoProgrammes(
            prev.eligibility.length > 0 ? prev.eligibility : defaultProgrammes,
            response.programme_branches ?? [],
            response.branch_states ?? []
          ),
        }));
      } catch (e) {
        console.error("Failed to load custom eligibility branches:", e);
      }
    };

    fetchCustomBranches();
  }, [api]);

  const updateFormData = (field, value) => {
    setFormData((prev) => ({ ...prev, [field]: value }));
  };

  const updateCompanyProfile = (
    field,
    value
  ) => {
    setFormData((prev) => ({
      ...prev,
      companyProfile: {
        ...prev.companyProfile,
        [field]: value,
      },
    }));
  };

  const handleSubmit = async () => {
    // Validate required fields
    if (!formData[k.keys.title] || !formData[k.keys.description]) {
      setError("Please fill in all required fields");
      setActiveTab(1);
      return;
    }

    const allDeclarations = Object.values(formData.declarations).every(Boolean);
    if (!allDeclarations) {
      setError("Please accept all declarations");
      setActiveTab(5);
      return;
    }

    if (!formData.signatory.name) {
      setError("Please provide signatory details");
      setActiveTab(5);
      return;
    }

    setSubmitting(true);
    setError(null);

    try {
      const payload = {
        [k.columns.title]: formData[k.keys.title],
        [k.columns.description]: formData[k.keys.description],
        [k.columns.location]: k.location(formData[k.keys.location]),
        ...k.payPayload(formData),
        vacancies: formData.expectedHires ? parseInt(formData.expectedHires) : null,
        form_data: JSON.stringify(formData),
        status: "submitted",
      };

      const path = draftId ? `${apiPrefix}/${kind}s/${draftId}` : `${apiPrefix}/${kind}s`;
      const method = draftId ? "PUT" : "POST";

      const response = await api(path, {
        method,
        body: JSON.stringify(payload),
      });

      setDraftId(response[kind].id);
      setSubmitted(true);
      setSnackbar({ open: true, message: `${label} submitted successfully!`, severity: "success" });
      onSaved?.(response[kind].id);
    } catch (e) {
      const message = e instanceof Error ? e.message : "Submission failed";
      setError(message);
    } finally {
      setSubmitting(false);
    }
  };

  const canProceed = useMemo(() => {
    switch (activeTab) {
      case 0:
        return true;
      case 1:
        return !!formData[k.keys.title] && hasContent(formData[k.keys.description]);
      case 2:
        return (
          formData.eligibility.some((p) => p.branches.some((b) => b.selected)) &&
          !!formData.graduatingBatch &&
          eligibilityNumbersValid(formData.eligibility, formData.minTenthPercent, formData.minTwelfthPercent)
        );
      case 3:
        return k.hasPay(formData);
      case 4: {
        const todayStr = new Date().toLocaleDateString('en-CA');
        return (
          formData.selectionRounds.some((r) => r.enabled) &&
          formData.selectionRounds.filter((r) => r.enabled).every((r) => !r.date || r.date >= todayStr)
        );
      }
      case 5:
        return Object.values(formData.declarations).every(Boolean);
      default:
        return true;
    }
  }, [activeTab, formData, k]);

  return (
    <Box>
      {/* Graduating Batch Selection Dialog */}
      <GraduatingBatchDialog
        open={showBatchDialog && !formData.graduatingBatch}
        onConfirm={handleBatchConfirm}
        onBack={handleCancel}
        initialBatch={formData.graduatingBatch || initialData?.graduatingBatch || ""}
        formType={label}
      />

      {/* Lock warning dialog for existing JNF */}
      <Dialog
        open={showLockWarning}
        onClose={() => setShowLockWarning(false)}
        maxWidth="xs"
      >
        <DialogTitle sx={{ display: 'flex', alignItems: 'center', gap: 1, bgcolor: 'warning.light', color: 'warning.contrastText', py: 1.5 }}>
          <WarningAmberIcon /> Lock Notice
        </DialogTitle>
        <DialogContent sx={{ mt: 2 }}>
          <DialogContentText>
            You have selected passout batch <strong>{formData.graduatingBatch}</strong>.
            <br /><br />
            The passout batch for this JNF is locked and cannot be modified. If you need to hire for a different batch, you will need to create a new JNF.
          </DialogContentText>
        </DialogContent>
        <DialogActions sx={{ px: 3, pb: 2 }}>
          <Button onClick={() => setShowLockWarning(false)} variant="contained" color="warning" autoFocus>
            I Understand
          </Button>
        </DialogActions>
      </Dialog>

      {/* Header */}
      <Paper
        elevation={0}
        sx={{
          bgcolor: "transparent",
          p: 0,
          mb: 3,
        }}
      >
        <Stack direction="row" justifyContent="space-between" alignItems="center">
          <Box>
            {formData[k.keys.title] && (
              <Typography variant="h6" fontWeight={700} sx={{ textTransform: "uppercase", fontSize: "1.1rem", mb: 0.5 }}>
                {`${k.text.emoji} ${formData[k.keys.title]}`}
              </Typography>
            )}
            <Typography variant="h5" fontWeight={600}>
              {`${k.text.name} (${label})`}
            </Typography>
            <Typography variant="body2" color="text.secondary">
              IIT (ISM) Dhanbad — Career Development Centre
            </Typography>
          </Box>
          <Stack direction="row" spacing={2} alignItems="center">
            {formData.graduatingBatch && (
              <Chip
                icon={<SchoolIcon style={{}} />}
                label={`Passout Batch of ${formData.graduatingBatch}`}
                sx={{
                  fontWeight: 600,
                  fontSize: "0.9rem",
                  px: 1.5,
                  py: 2,
                }}
              />
            )}
            <Stack direction="row" spacing={1} alignItems="center">
              {saving && (
                <Stack direction="row" spacing={1} alignItems="center">
                  <CircularProgress size={16} />
                  <Typography variant="caption">Saving...</Typography>
                </Stack>
              )}
              {draftId && (
                <Typography variant="caption" sx={{ px: 1, py: 0.5, borderRadius: 1 }}>
                  Draft #{draftId}
                </Typography>
              )}
            </Stack>
          </Stack>
        </Stack>
      </Paper>

      {formData.graduatingBatch && (
        <Alert
          severity="info"
          icon={<SchoolIcon />}
          sx={{
            mb: 3,
            fontWeight: 500,
            bgcolor: (theme) => alpha(theme.palette.info.main, 0.08),
            border: "1px solid",
            borderColor: "info.light",
          }}
        >
          You are currently Hiring for Passout Batch <strong>{formData.graduatingBatch}</strong>. This choice is locked for this JNF. If you need to hire for a different batch, you will need to create a new JNF.
        </Alert>
      )}

      {/* Tab Navigation */}
      <Paper sx={{ mb: 3 }}>
        <Tabs
          value={activeTab}
          onChange={(_, v) => setActiveTab(v)}
          variant="scrollable"
          scrollButtons="auto"
          sx={{
            "& .MuiTab-root": {
              minHeight: 64,
              textTransform: "none",
              fontWeight: 500,
            },
          }}
        >
          {tabsFor(k).map((tab) => (
            <Tab
              key={tab.label}
              icon={tab.icon}
              label={tab.label}
              iconPosition="start"
              sx={{
                "&.Mui-selected": { bgcolor: alpha(k.accent, 0.08) },
              }}
            />
          ))}
        </Tabs>
      </Paper>

      {error && (
        <Alert severity="error" sx={{ mb: 2 }} onClose={() => setError(null)}>
          {error}
        </Alert>
      )}

      <Alert severity="info" sx={{ mb: 2 }}>
        Fields marked with * are compulsory. Please review all values carefully before submitting.
      </Alert>

      {/* Tab Content */}
      <Box sx={{ minHeight: 400 }}>
        {/* Tab 0: Company Profile */}
        {activeTab === 0 && (
          <Stack spacing={3}>
            <FormSection
              title="Company Profile"
              subtitle="Enter the company information for this posting"
              icon={<DescriptionIcon />}
            >
              <Stack spacing={3}>
                <Stack direction={{ xs: "column", md: "row" }} spacing={2}>
                  <TextField
                    fullWidth
                    label="Company Name"
                    value={formData.companyProfile.name}
                    onChange={(e) => updateCompanyProfile("name", e.target.value)}
                  />
                  <SectorAutocomplete
                    value={formData.companyProfile.sector}
                    onChange={(val) => updateCompanyProfile("sector", val)}
                    label="Sector"
                  />
                </Stack>

                <Stack direction={{ xs: "column", md: "row" }} spacing={2}>
                  <TextField
                    fullWidth
                    label="Website"
                    value={formData.companyProfile.website}
                    onChange={(e) => updateCompanyProfile("website", e.target.value)}
                  />
                  <TextField
                    fullWidth
                    label="Number of Employees"
                    value={formData.companyProfile.employeeCount}
                    onChange={(e) => updateCompanyProfile("employeeCount", e.target.value)}
                  />
                </Stack>

                <TextField
                  fullWidth
                  multiline
                  rows={2}
                  label="Postal Address"
                  value={formData.companyProfile.postalAddress}
                  onChange={(e) => updateCompanyProfile("postalAddress", e.target.value)}
                />

                <Stack direction={{ xs: "column", md: "row" }} spacing={2}>
                  <TextField
                    fullWidth
                    label="Category / Organization Type"
                    value={formData.companyProfile.categoryOrgType}
                    onChange={(e) => updateCompanyProfile("categoryOrgType", e.target.value)}
                  />
                  <TextField
                    fullWidth
                    type="date"
                    label="Date of Establishment"
                    value={formData.companyProfile.dateOfEstablishment}
                    onChange={(e) => updateCompanyProfile("dateOfEstablishment", e.target.value)}
                    InputLabelProps={{ shrink: true }}
                    inputProps={{ max: new Date().toISOString().split('T')[0] }}
                  />
                </Stack>

                <Stack direction={{ xs: "column", md: "row" }} spacing={2}>
                  <TextField
                    fullWidth
                    label="Annual Turnover"
                    value={formData.companyProfile.annualTurnover}
                    onChange={(e) => updateCompanyProfile("annualTurnover", e.target.value)}
                  />
                  <TextField
                    fullWidth
                    label="LinkedIn URL"
                    value={formData.companyProfile.linkedinUrl}
                    onChange={(e) => updateCompanyProfile("linkedinUrl", e.target.value)}
                  />
                </Stack>

                <Stack direction={{ xs: "column", md: "row" }} spacing={2}>
                  <TextField
                    fullWidth
                    label="Industry Sector Tags"
                    value={formData.companyProfile.industrySectorTags}
                    onChange={(e) => updateCompanyProfile("industrySectorTags", e.target.value)}
                    helperText="Separate with commas"
                  />
                  <TextField
                    fullWidth
                    label="If MNC — HQ Country/City"
                    value={formData.companyProfile.mncHqCountryCity}
                    onChange={(e) => updateCompanyProfile("mncHqCountryCity", e.target.value)}
                  />
                </Stack>

                <TextField
                  fullWidth
                  label="Nature of Business"
                  value={formData.companyProfile.natureOfBusiness}
                  onChange={(e) => updateCompanyProfile("natureOfBusiness", e.target.value)}
                />

                <RichTextEditor
                  label="Company Description"
                  value={formData.companyProfile.companyDescription}
                  onChange={(val) => updateCompanyProfile("companyDescription", val)}
                />
              </Stack>
            </FormSection>
          </Stack>
        )}

        {/* Tab 1: Job / Internship Details */}
        {activeTab === 1 && (
          <Stack spacing={3}>
            <FormSection title={k.text.basicTitle} icon={<WorkIcon />} required>
              <Stack spacing={3}>
                <Stack direction={{ xs: "column", md: "row" }} spacing={2}>
                  <TextField
                    fullWidth
                    label={k.text.titleLabel}
                    value={formData[k.keys.title]}
                    onChange={(e) => {
                      updateFormData(k.keys.title, e.target.value);
                    }}
                    required
                    placeholder={k.text.titlePlaceholder}
                    helperText="This will be displayed to students"
                  />
                  <TextField
                    fullWidth
                    label={k.text.designationLabel}
                    value={formData[k.keys.designation]}
                    onChange={(e) => {
                      updateFormData(k.keys.designation, e.target.value);
                    }}
                    placeholder={k.text.designationPlaceholder}
                    helperText={k.text.designationHelper}
                  />
                </Stack>

                <Stack direction={{ xs: "column", md: "row" }} spacing={2}>
                  <TextField
                    fullWidth
                    label="Place of Posting"
                    value={formData[k.keys.location]}
                    onChange={(e) => {
                      updateFormData(k.keys.location, e.target.value);
                    }}
                    placeholder={k.text.locationPlaceholder}
                  />
                  <FormControl fullWidth>
                    <InputLabel>Work Mode</InputLabel>
                    <Select
                      value={formData.workMode}
                      label="Work Mode"
                      onChange={(e) => updateFormData("workMode", e.target.value)}
                    >
                      <MenuItem value="onsite">On-site / Office</MenuItem>
                      <MenuItem value="remote">Remote / Work from Home</MenuItem>
                      <MenuItem value="hybrid">Hybrid</MenuItem>
                    </Select>
                  </FormControl>
                </Stack>

                <Stack direction={{ xs: "column", md: "row" }} spacing={2}>
                  <TextField
                    fullWidth
                    type="number"
                    label={k.text.hiresLabel}
                    value={formData.expectedHires}
                    onChange={(e) => {
                      updateFormData("expectedHires", e.target.value);
                    }}
                    placeholder="e.g., 10"
                    helperText={k.text.hiresHelper}
                  />
                  <TextField
                    fullWidth
                    type="number"
                    label={k.extraNumber.label}
                    value={formData[k.extraNumber.key]}
                    onChange={(e) => {
                      updateFormData(k.extraNumber.key, e.target.value);
                    }}
                    placeholder={k.extraNumber.placeholder}
                    helperText={k.extraNumber.helperText}
                  />
                  <TextField
                    fullWidth
                    type="month"
                    label={k.text.monthLabel}
                    value={formData.joiningMonth}
                    onChange={(e) => {
                      updateFormData("joiningMonth", e.target.value);
                    }}
                    InputLabelProps={{ shrink: true }}
                    inputProps={{
                      min: (() => {
                        const d = new Date();
                        let m = d.getMonth() + 2;
                        let y = d.getFullYear();
                        if (m > 12) { m = 1; y++; }
                        return `${y}-${String(m).padStart(2, '0')}`;
                      })(),
                    }}
                  />
                </Stack>
              </Stack>
            </FormSection>

            <FormSection title={k.text.descriptionTitle} icon={<DescriptionIcon />} required>
              <Stack spacing={3}>
                <RichTextEditor
                  label={k.text.descriptionLabel}
                  value={formData[k.keys.description]}
                  onChange={(val) => updateFormData(k.keys.description, val)}
                  placeholder={k.text.descriptionPlaceholder}
                  helperText={`${formData[k.keys.description].replace(/<[^>]*>?/gm, '').length}/5000 characters`}
                />

                <SkillsTagInput
                  value={formData.skills}
                  onChange={(skills) => updateFormData("skills", skills)}
                  label="Required Skills"
                />

                <TextField
                  fullWidth
                  multiline
                  rows={3}
                  label="Additional Information"
                  value={formData.additionalInfo}
                  onChange={(e) => updateFormData("additionalInfo", e.target.value)}
                  placeholder={k.text.additionalPlaceholder}
                  helperText={k.text.additionalHelper}
                />

                <Stack direction={{ xs: "column", md: "row" }} spacing={2}>
                  <TextField
                    fullWidth
                    label="Company Registration Link (if any)"
                    value={formData.registrationLink}
                    onChange={(e) => updateFormData("registrationLink", e.target.value)}
                    placeholder="https://..."
                    helperText={k.text.registrationHelper}
                  />
                </Stack>
              </Stack>
            </FormSection>
          </Stack>
        )}

        {/* Tab 2: Eligibility */}
        {activeTab === 2 && (
          <FormSection
            title="Eligibility Criteria"
            subtitle="Select eligible programmes and branches, set CGPA requirements"
            icon={<SchoolIcon />}
            required
          >
            <Stack spacing={3}>
              {/* Gender Filter */}
              <Paper sx={{ p: 2, bgcolor: "grey.50" }}>
                <Stack direction={{ xs: "column", md: "row" }} spacing={3} alignItems={{ md: "center" }}>
                  <Typography variant="subtitle2" fontWeight={600}>
                    Gender Preference:
                  </Typography>
                  <RadioGroup
                    row
                    value={formData.genderFilter}
                    onChange={(e) => updateFormData("genderFilter", e.target.value)}
                  >
                    <FormControlLabel value="all" control={<Radio />} label="All Genders" />
                    <FormControlLabel value="male" control={<Radio />} label="Male Only" />
                    <FormControlLabel value="female" control={<Radio />} label="Female Only" />
                  </RadioGroup>
                </Stack>
              </Paper>

              <EligibilityGrid
                value={formData.eligibility}
                onChange={(v) => updateFormData("eligibility", v)}
                globalCgpa={formData.globalCgpa}
                onGlobalCgpaChange={(v) => updateFormData("globalCgpa", v)}
                globalBacklogs={formData.globalBacklogs}
                onGlobalBacklogsChange={(v) => updateFormData("globalBacklogs", v)}
                graduatingBatch={formData.graduatingBatch}
                batchReadOnly
              />

              {/* Optional school-marks cutoffs (Phase 2) */}
              <Stack direction={{ xs: "column", sm: "row" }} spacing={2}>
                <TextField
                  fullWidth
                  type="number"
                  label="Minimum Class X Percentage (optional)"
                  value={formData.minTenthPercent ?? ""}
                  onChange={(e) => updateFormData("minTenthPercent", e.target.value)}
                  inputProps={{ min: 0, max: 100, step: 0.01 }}
                  error={!isValidPercent(formData.minTenthPercent)}
                  helperText={isValidPercent(formData.minTenthPercent) ? "Leave blank for no cutoff" : "Enter a value between 0 and 100 (up to 2 decimals)"}
                />
                <TextField
                  fullWidth
                  type="number"
                  label="Minimum Class XII Percentage (optional)"
                  value={formData.minTwelfthPercent ?? ""}
                  onChange={(e) => updateFormData("minTwelfthPercent", e.target.value)}
                  inputProps={{ min: 0, max: 100, step: 0.01 }}
                  error={!isValidPercent(formData.minTwelfthPercent)}
                  helperText={isValidPercent(formData.minTwelfthPercent) ? "Leave blank for no cutoff" : "Enter a value between 0 and 100 (up to 2 decimals)"}
                />
              </Stack>

              <TextField
                fullWidth
                multiline
                rows={2}
                label="Any Specific Requirements related to SLP (Skill-based Learning Program)"
                value={formData.slpRequirement}
                onChange={(e) => updateFormData("slpRequirement", e.target.value)}
                placeholder="Mention any specific skill or certification requirements..."
              />
            </Stack>
          </FormSection>
        )}

        {/* Tab 3: Compensation (JNF) / Stipend (INF) */}
        {activeTab === 3 && (
          <FormSection
            title={k.text.payTitle}
            subtitle={k.text.paySubtitle}
            icon={<PaidIcon />}
            required
          >
            {kind === "jnf" ? (
            <SalaryGrid
              currency={formData.currency}
              onCurrencyChange={(v) => updateFormData("currency", v)}
              sameForAll={formData.salarySameForAll}
              onSameForAllChange={(v) => updateFormData("salarySameForAll", v)}
              programmeSalaries={formData.programmeSalaries}
              onProgrammeSalariesChange={(v) => updateFormData("programmeSalaries", v)}
              salaryComponents={formData.salaryComponents}
              onSalaryComponentsChange={(v) => updateFormData("salaryComponents", v)}
              eligibleProgrammes={formData.eligibility}
            />
            ) : (
            <StipendGrid
              currency={formData.currency}
              onCurrencyChange={(v) => updateFormData("currency", v)}
              sameForAll={formData.stipendSameForAll}
              onSameForAllChange={(v) => updateFormData("stipendSameForAll", v)}
              programmeStipends={formData.programmeStipends}
              onProgrammeStipendsChange={(v) => updateFormData("programmeStipends", v)}
              ppoProvision={formData.ppoProvision}
              onPpoProvisionChange={(v) => updateFormData("ppoProvision", v)}
              ppoCtc={formData.ppoCtc}
              onPpoCtcChange={(v) => updateFormData("ppoCtc", v)}
              eligibleProgrammes={formData.eligibility}
            />
            )}
          </FormSection>
        )}

        {/* Tab 4: Selection Process */}
        {activeTab === 4 && (
          <Stack spacing={3}>
            <FormSection
              title="Selection Process"
              subtitle={k.text.selectionSubtitle}
              icon={<AssignmentIcon />}
              required
            >
              <SelectionProcessBuilder
                value={formData.selectionRounds}
                onChange={(v) => updateFormData("selectionRounds", v)}
              />
            </FormSection>
          </Stack>
        )}

        {/* Tab 5: Declaration */}
        {activeTab === 5 && (
          <FormSection
            title="Declaration & Agreement"
            subtitle="Review and accept the terms before submission"
            icon={<DescriptionIcon />}
            required
          >
            <DeclarationChecklist
              formType={kind}
              draftId={draftId}
              api={api}
              apiPrefix={apiPrefix}
              declarations={formData.declarations}
              onDeclarationsChange={(v) => updateFormData("declarations", v)}
            />
          </FormSection>
        )}

        {/* Tab 6: Preview & Submit */}
        {activeTab === 6 && (
          <Preview
            companyProfile={formData.companyProfile}
            {...(kind === "jnf"
              ? {
                  jobDetails: {
                    title: formData.jobTitle,
                    designation: formData.jobDesignation,
                    location: formData.jobLocation,
                    workMode: formData.workMode,
                    expectedHires: formData.expectedHires,
                    minimumHires: formData.minimumHires,
                    joiningMonth: formData.joiningMonth,
                    skills: formData.skills,
                    description: formData.jobDescription,
                    registrationLink: formData.registrationLink,
                    additionalInfo: formData.additionalInfo,
                  },
                  salary: {
                    currency: formData.currency,
                    programmeSalaries: formData.programmeSalaries,
                    components: formData.salaryComponents,
                  },
                }
              : {
                  internshipDetails: {
                    title: formData.internshipTitle,
                    designation: formData.internshipDesignation,
                    location: formData.internshipLocation,
                    workMode: formData.workMode,
                    expectedHires: formData.expectedHires,
                    duration: formData.duration,
                    joiningMonth: formData.joiningMonth,
                    skills: formData.skills,
                    description: formData.internshipDescription,
                    registrationLink: formData.registrationLink,
                    additionalInfo: formData.additionalInfo,
                  },
                  stipend: {
                    currency: formData.currency,
                    programmeStipends: formData.programmeStipends,
                    ppoProvision: formData.ppoProvision,
                    ppoCtc: formData.ppoCtc,
                  },
                })}
            eligibility={formData.eligibility}
            globalCgpa={formData.globalCgpa}
            globalBacklogs={formData.globalBacklogs}
            genderFilter={formData.genderFilter}
            slpRequirement={formData.slpRequirement}
            minTenthPercent={formData.minTenthPercent}
            minTwelfthPercent={formData.minTwelfthPercent}
            graduatingBatch={formData.graduatingBatch}
            selectionProcess={{
              rounds: formData.selectionRounds,
            }}
            declarations={formData.declarations}
            signatory={formData.signatory}
            onSignatoryChange={(v) => updateFormData("signatory", v)}
            companyLogoUrl={formData.companyProfile.logoUrl}
            onNavigateToTab={setActiveTab}
          />
        )}
      </Box>

      {/* Navigation Buttons */}
      <Paper sx={{ p: 2, mt: 3, position: "sticky", bottom: 0, zIndex: 10 }}>
        <Stack direction="row" justifyContent="space-between" alignItems="center">
          <Button
            variant="outlined"
            disabled={activeTab === 0}
            onClick={() => setActiveTab((t) => t - 1)}
          >
            Previous
          </Button>

          <Stack direction="row" spacing={2}>
            <Button
              variant="outlined"
              startIcon={<SaveIcon />}
              onClick={autoSave}
              disabled={saving}
            >
              Save Draft
            </Button>

            {activeTab < 6 ? (
              <Button
                variant="contained"
                color={k.nextColor}
                onClick={() => setActiveTab((t) => t + 1)}
                disabled={!canProceed}
              >
                Next
              </Button>
            ) : (
              <Button
                variant="contained"
                color="secondary"
                startIcon={submitting ? <CircularProgress size={16} color="inherit" /> : <SendIcon />}
                onClick={handleSubmit}
                disabled={submitting}
              >
                {submitting ? "Submitting..." : `Submit ${label}`}
              </Button>
            )}
          </Stack>
        </Stack>
      </Paper>

      {/* Snackbar */}
      <Snackbar
        open={snackbar.open}
        autoHideDuration={3000}
        onClose={() => setSnackbar((s) => ({ ...s, open: false }))}
      >
        <Alert severity={snackbar.severity} onClose={() => setSnackbar((s) => ({ ...s, open: false }))}>
          {snackbar.message}
        </Alert>
      </Snackbar>
    </Box>
  );
}
