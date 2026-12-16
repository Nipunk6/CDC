"use client";

import { InfPreview, JnfPreview } from "@/components/forms/shared/formpreview";

/** The kind-specific details and pay props of the read-only preview. */
function previewDetails(kind, formData, form) {
  if (kind === "jnf") {
    return {
      jobDetails: {
        title: formData.jobTitle || form?.job_title || "",
        designation: formData.jobDesignation || "",
        location: formData.jobLocation || form?.job_location || "",
        workMode: formData.workMode || "onsite",
        expectedHires: formData.expectedHires || form?.vacancies?.toString() || "",
        minimumHires: formData.minimumHires || "",
        joiningMonth: formData.joiningMonth || "",
        skills: formData.skills || [],
        description: formData.jobDescription || form?.job_description || "",
        registrationLink: formData.registrationLink || "",
        additionalInfo: formData.additionalInfo || "",
      },
      salary: {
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
      },
    };
  }
  return {
      internshipDetails: {
        title: formData.internshipTitle || form?.internship_title || "",
        designation: formData.internshipDesignation || "",
        location: formData.internshipLocation || form?.internship_location || "",
        workMode: formData.workMode || "onsite",
        expectedHires: formData.expectedHires || form?.vacancies?.toString() || "",
        duration: formData.duration || form?.internship_duration_weeks?.toString() || "",
        joiningMonth: formData.joiningMonth || "",
        skills: formData.skills || [],
        description: formData.internshipDescription || form?.internship_description || "",
        registrationLink: formData.registrationLink || "",
        additionalInfo: formData.additionalInfo || "",
      },
      stipend: {
        currency: (formData.currency) || "INR",
        programmeStipends: formData.programmeStipends || [],
        ppoProvision: formData.ppoProvision ?? false,
        ppoCtc: formData.ppoCtc || "",
      },
  };
}

/**
 * The read-only preview of a submitted JNF or INF, as the company and the admin see it. kind is "jnf" or "inf";
 * extra props (the admin page's 10th/12th cutoffs) pass straight through to the preview.
 */
export default function KindPreview({ kind, form, formData, ...extra }) {
  const Preview = kind === "jnf" ? JnfPreview : InfPreview;
  return (
    <Preview
      readOnly={true}
      companyLogoUrl={form?.company?.logo_url || formData.companyProfile?.logoUrl || null}
      companyProfile={{
        name: formData.companyProfile?.name || form?.company?.name || "",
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
      eligibility={formData.eligibility || []}
      globalCgpa={formData.globalCgpa || "7.0"}
      globalBacklogs={formData.globalBacklogs ?? false}
      genderFilter={formData.genderFilter || "all"}
      slpRequirement={formData.slpRequirement || ""}
      graduatingBatch={formData.graduatingBatch || form?.graduating_batch || ""}
      {...previewDetails(kind, formData, form)}
      {...extra}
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
  );
}
