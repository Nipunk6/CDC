"use client";

import { useState, use, Suspense } from "react";
import DesktopDownload from "@/components/shared/desktopdownload";
import Link from "next/link";
import Image from "next/image";
import { useRouter, useSearchParams } from "next/navigation";
import { getSession, signIn } from "next-auth/react";
import { yupResolver } from "@hookform/resolvers/yup";
import {
  Alert,
  Box,
  Button,
  CircularProgress,
  Divider,
  Grid2,
  IconButton,
  InputAdornment,
  Paper,
  Stack,
  TextField,
  Typography,
} from "@mui/material";
import { useForm } from "react-hook-form";
import * as yup from "yup";
import ArrowBackIcon from "@mui/icons-material/ArrowBack";
import VisibilityIcon from "@mui/icons-material/Visibility";
import VisibilityOffIcon from "@mui/icons-material/VisibilityOff";
import LoginIcon from "@mui/icons-material/Login";
import BusinessIcon from "@mui/icons-material/Business";
import SecurityIcon from "@mui/icons-material/Security";
import SpeedIcon from "@mui/icons-material/Speed";
import SupportAgentIcon from "@mui/icons-material/SupportAgent";
import SupervisorAccountIcon from "@mui/icons-material/SupervisorAccount";
import RateReviewIcon from "@mui/icons-material/RateReview";
import SettingsIcon from "@mui/icons-material/Settings";
import NotificationsActiveIcon from "@mui/icons-material/NotificationsActive";
import SchoolIcon from "@mui/icons-material/School";
import WorkOutlineIcon from "@mui/icons-material/WorkOutline";
import DescriptionIcon from "@mui/icons-material/Description";
import EventAvailableIcon from "@mui/icons-material/EventAvailable";
import { safeCallbackUrl } from "@/lib/safecallbackurl";
import { API_BASE } from "@/lib/constants";


// `identifier` is the email (admin/recruiter) or the roll number (student); `$isStudent` comes from the
// form's validation context. Keeping it a single required field keeps the yup/react-hook-form types aligned.
const schema = yup.object({
  identifier: yup
    .string()
    .trim()
    .required("Email is required")
    .when("$isStudent", {
      is: true,
      then: (field) => field.required("Roll number is required"),
      otherwise: (field) => field.email("Enter a valid email"),
    }),
  password: yup.string().required("Password is required"),
});

const recruiterFeatures = [
  {
    icon: <BusinessIcon sx={{ fontSize: 28 }} />,
    title: "Easy JNF/INF Submission",
    desc: "Streamlined forms for job and internship notifications",
  },
  {
    icon: <SpeedIcon sx={{ fontSize: 28 }} />,
    title: "Quick Processing",
    desc: "Fast review and approval by CDC team",
  },
  {
    icon: <SecurityIcon sx={{ fontSize: 28 }} />,
    title: "Secure Platform",
    desc: "Your data is protected with enterprise security",
  },
  {
    icon: <SupportAgentIcon sx={{ fontSize: 28 }} />,
    title: "24/7 Support",
    desc: "Dedicated support for all your queries",
  },
];

const adminFeatures = [
  {
    icon: <SupervisorAccountIcon sx={{ fontSize: 28 }} />,
    title: "Centralized Dashboard",
    desc: "Manage placements and track overall company activity",
  },
  {
    icon: <RateReviewIcon sx={{ fontSize: 28 }} />,
    title: "JNF & INF Reviews",
    desc: "Verify and approve job/internship notification forms easily",
  },
  {
    icon: <SettingsIcon sx={{ fontSize: 28 }} />,
    title: "Program & Branch Controls",
    desc: "Configure academic branches and placement parameters",
  },
  {
    icon: <NotificationsActiveIcon sx={{ fontSize: 28 }} />,
    title: "Notification Dispatch",
    desc: "Send announcements and updates to recruiters instantly",
  },
];

const studentFeatures = [
  {
    icon: <WorkOutlineIcon sx={{ fontSize: 28 }} />,
    title: "Job & Internship Profiles",
    desc: "Browse every job profile opened for your batch and see your eligibility instantly",
  },
  {
    icon: <DescriptionIcon sx={{ fontSize: 28 }} />,
    title: "Resumes & Applications",
    desc: "Upload verified resumes and apply with one click before the deadline",
  },
  {
    icon: <SchoolIcon sx={{ fontSize: 28 }} />,
    title: "Live Selection Trail",
    desc: "Track shortlists, stages and final results as CDC publishes them",
  },
  {
    icon: <EventAvailableIcon sx={{ fontSize: 28 }} />,
    title: "Events & Calendar",
    desc: "PPTs, workshops and deadlines in one place",
  },
];

// Phase 3 (P0.2): mentors sign in by email. Their pages arrive with the mentor milestone (P8).
const mentorFeatures = [
  {
    icon: <SupervisorAccountIcon sx={{ fontSize: 28 }} />,
    title: "Your Mentees",
    desc: "See the students assigned to you by the CDC",
  },
  {
    icon: <DescriptionIcon sx={{ fontSize: 28 }} />,
    title: "Resume Verification",
    desc: "Review and verify the resumes of your own mentees",
  },
  {
    icon: <NotificationsActiveIcon sx={{ fontSize: 28 }} />,
    title: "Notifications",
    desc: "Know when a mentee uploads or replaces a resume",
  },
];

function LoginForm({ type }) {
  const router = useRouter();
  const searchParams = useSearchParams();
  // SEC-005: only a same-site path is honoured after login (see lib/safecallbackurl.js).
  const callbackUrl = searchParams.get("callbackUrl");
  const sessionExpired = searchParams.get("reason") === "expired";

  // Validate the type parameter
  const variant = type === "admin" ? "admin" : type === "student" ? "student" : type === "mentor" ? "mentor" : "recruiter";
  const isAdmin = variant === "admin";
  const isStudent = variant === "student";
  const isMentor = variant === "mentor";
  const displayType = isAdmin ? "Admin" : isStudent ? "Student" : isMentor ? "Mentor" : "Recruiter";

  const [error, setError] = useState(null);
  const [resetMessage, setResetMessage] = useState(null);
  const [resetError, setResetError] = useState(null);
  const [isSendingReset, setIsSendingReset] = useState(false);
  const [showPassword, setShowPassword] = useState(false);

  const {
    register,
    handleSubmit,
    watch,
    formState: { errors, isSubmitting },
  } = useForm({
    resolver: yupResolver(schema),
    context: { isStudent },
  });

  const onSubmit = async (values) => {
    setError(null);

    const result = await signIn("credentials", {
      ...(isStudent ? { rollNo: values.identifier } : { email: values.identifier }),
      password: values.password,
      loginType: variant,
      redirect: false,
    });

    if (!result || result.error) {
      const errorMsg = result?.error || "";
      if (errorMsg.includes("admin_only") || errorMsg.includes("AdminOnlyError")) {
        setError("This account is not authorized as an administrator. Please log in from the Recruiter portal.");
      } else if (errorMsg.includes("recruiter_only") || errorMsg.includes("RecruiterOnlyError")) {
        setError("This account is not a recruiter account. Please use the sign-in page for your own portal.");
      } else if (errorMsg.includes("student_only") || errorMsg.includes("StudentOnlyError")) {
        setError("This account is not a student account. Please log in from the Recruiter or Admin portal.");
      } else if (errorMsg.includes("mentor_only") || errorMsg.includes("MentorOnlyError")) {
        setError("This account is not a mentor account. Please use the sign-in page for your own portal.");
      } else {
        setError(isStudent ? "Invalid roll number or password." : "Invalid email or password.");
      }
      return;
    }

    const session = await getSession();
    const role = session?.user?.role;

    if (role === "admin") {
      router.replace(safeCallbackUrl(callbackUrl, "/admin"));
      return;
    }

    if (role === "student") {
      router.replace(safeCallbackUrl(callbackUrl, "/student"));
      return;
    }

    if (role === "mentor") {
      router.replace(safeCallbackUrl(callbackUrl, "/mentor"));
      return;
    }

    router.replace(safeCallbackUrl(callbackUrl, "/company"));
  };

  const handleForgotPassword = async () => {
    setResetError(null);
    setResetMessage(null);

    const identifier = watch("identifier")?.trim();

    if (!identifier) {
      setResetError(
        isStudent
          ? "Enter your roll number in the Roll Number field first."
          : "Enter your registered email in the Email Address field first."
      );
      return;
    }

    setIsSendingReset(true);

    try {
      const response = await fetch(`${API_BASE}/auth/forgot-password`, {
        method: "POST",
        headers: {
          "Content-Type": "application/json",
          Accept: "application/json",
        },
        body: JSON.stringify(isStudent ? { roll_no: identifier } : { email: identifier }),
      });

      const data = await response.json().catch(() => ({}));

      if (!response.ok) {
        setResetError(
          data.message ??
          "Unable to send reset link right now. Please try again."
        );
        return;
      }

      setResetMessage(
        isStudent
          ? "If the roll number is registered, a time-limited reset link has been sent to your institute email."
          : "We have sent a time-limited password reset link to your registered email address."
      );
    } catch {
      setResetError("Network error while sending reset link. Please try again.");
    } finally {
      setIsSendingReset(false);
    }
  };

  const currentFeatures = isAdmin ? adminFeatures : isStudent ? studentFeatures : isMentor ? mentorFeatures : recruiterFeatures;


  return (
    <Box sx={{ minHeight: "100vh", display: "flex" }}>
      {/* Left Panel - Branding */}
      <Box
        sx={{
          display: { xs: "none", md: "flex" },
          width: "45%",
          bgcolor: "primary.main",
          color: "white",
          flexDirection: "column",
          justifyContent: "center",
          p: 6,
          position: "relative",
          overflow: "hidden",
        }}
      >
        <Stack spacing={4} sx={{ position: "relative", zIndex: 1 }}>
          {/* Logo */}
          <Box
            component={Link}
            href="/"
            sx={{ textDecoration: "none", color: "inherit", width: "fit-content" }}
          >
            <Stack direction="row" spacing={2} alignItems="center">
              <Box
                sx={{
                  width: 60,
                  height: 60,
                  display: "flex",
                  alignItems: "center",
                  justifyContent: "center",
                }}
              >
                <Image
                  src="/images/iitism-logo.png"
                  alt="IIT ISM Logo"
                  width={54}
                  height={54}
                  style={{ objectFit: "contain" }}
                />
              </Box>
              <Box>
                <Typography variant="h5" fontWeight={700}>
                  IIT ISM CDC Portal
                </Typography>
                <Typography variant="body2" sx={{ opacity: 0.9 }}>
                  Career Development Centre
                </Typography>
              </Box>
            </Stack>
          </Box>

          <Box>
            <Typography variant="h3" fontWeight={700} sx={{ mb: 2 }}>
              Welcome to the
              {" "}
              {displayType} Portal
            </Typography>
            <Typography variant="body1" sx={{ opacity: 0.9, maxWidth: 400 }}>
              {isAdmin
                ? "Manage all recruitment processes, JNF/INF reviews, and institutional configurations from a single secure dashboard."
                : isStudent
                  ? "Your placement season, organised. Browse job profiles, apply with verified resumes and follow every stage from one dashboard."
                  : isMentor
                    ? "Guide your mentees through placements. Review and verify the resumes of the students the CDC has assigned to you."
                    : "Connect with India's premier engineering talent. Submit JNFs and INFs seamlessly for campus placements and internships."}
            </Typography>
          </Box>

          <Divider sx={{ borderColor: "rgba(255,255,255,0.2)", my: 2 }} />

          {/* Features */}
          <Grid2 container spacing={3}>
            {currentFeatures.map((feature) => (
              <Grid2 key={feature.title} size={6}>
                <Stack direction="row" spacing={1.5} alignItems="flex-start">
                  <Box sx={{ color: "common.white", opacity: 0.85 }}>{feature.icon}</Box>
                  <Box>
                    <Typography variant="subtitle2" fontWeight={600}>
                      {feature.title}
                    </Typography>
                    <Typography variant="caption" sx={{ opacity: 0.8 }}>
                      {feature.desc}
                    </Typography>
                  </Box>
                </Stack>
              </Grid2>
            ))}
          </Grid2>

        </Stack>
      </Box>

      {/* Right Panel - Login Form */}
      <Box
        sx={{
          flex: 1,
          display: "flex",
          flexDirection: "column",
          justifyContent: "center",
          alignItems: "center",
          p: { xs: 3, sm: 6 },
          bgcolor: "grey.50",
        }}
      >
        <Paper
          elevation={0}
          sx={{
            width: "100%",
            maxWidth: 440,
            p: { xs: 3, sm: 5 },
            borderRadius: 3,
            border: "1px solid",
            borderColor: "divider",
          }}
        >
          <Stack spacing={4}>
            {/* Mobile Logo */}
            <Box
              sx={{
                display: { xs: "block", md: "none" },
                textAlign: "center",
                mb: 2,
              }}
            >
              <Stack
                component={Link}
                href="/"
                direction="row"
                spacing={1}
                alignItems="center"
                justifyContent="center"
                sx={{ textDecoration: "none" }}
              >
                <Image
                  src="/images/iitism-logo.png"
                  alt="IIT ISM Logo"
                  width={32}
                  height={32}
                  style={{ objectFit: "contain" }}
                />
                <Typography variant="h6" fontWeight={700} color="primary">
                  IIT ISM CDC Portal
                </Typography>
              </Stack>
            </Box>

            <Box>
              <Typography variant="h4" fontWeight={700} gutterBottom>
                {displayType} Sign In
              </Typography>
              <Typography color="text.secondary">
                Enter your credentials to access your dashboard
              </Typography>
            </Box>

            {sessionExpired && !error && (
              <Alert severity="info" sx={{ borderRadius: 2 }}>
                Your session has expired. Sign in again to continue.
              </Alert>
            )}

            {error && (
              <Alert severity="error" sx={{ borderRadius: 2 }}>
                {error}
              </Alert>
            )}

            {resetError && (
              <Alert severity="error" sx={{ borderRadius: 2 }}>
                {resetError}
              </Alert>
            )}

            {resetMessage && (
              <Alert severity="success" sx={{ borderRadius: 2 }}>
                {resetMessage}
              </Alert>
            )}

            <Box component="form" noValidate onSubmit={handleSubmit(onSubmit)}>
              <Stack spacing={3}>
                {isStudent ? (
                  <TextField
                    label="Roll Number"
                    type="text"
                    fullWidth
                    placeholder="22JE0459"
                    autoCapitalize="characters"
                    {...register("identifier")}
                    error={Boolean(errors.identifier)}
                    helperText={errors.identifier?.message}
                    InputProps={{
                      sx: { borderRadius: 2, textTransform: "uppercase" },
                    }}
                  />
                ) : (
                  <TextField
                    label="Email Address"
                    type="email"
                    fullWidth
                    placeholder={isAdmin ? "admin@iitism.ac.in" : isMentor ? "name@iitism.ac.in" : "company@example.com"}
                    {...register("identifier")}
                    error={Boolean(errors.identifier)}
                    helperText={errors.identifier?.message}
                    InputProps={{
                      sx: { borderRadius: 2 },
                    }}
                  />
                )}
                <TextField
                  label="Password"
                  type={showPassword ? "text" : "password"}
                  fullWidth
                  placeholder="••••••••"
                  {...register("password")}
                  error={Boolean(errors.password)}
                  helperText={errors.password?.message}
                  InputProps={{
                    sx: { borderRadius: 2 },
                    endAdornment: (
                      <InputAdornment position="end">
                        <IconButton
                          onClick={() => setShowPassword(!showPassword)}
                          edge="end"
                        >
                          {showPassword ? (
                            <VisibilityOffIcon />
                          ) : (
                            <VisibilityIcon />
                          )}
                        </IconButton>
                      </InputAdornment>
                    ),
                  }}
                />

                <Box sx={{ display: "flex", justifyContent: "flex-end", mt: -1 }}>
                  <Button
                    type="button"
                    variant="text"
                    size="small"
                    onClick={handleForgotPassword}
                    disabled={isSendingReset || isSubmitting}
                    sx={{ textTransform: "none", px: 0 }}
                  >
                    {isSendingReset ? "Sending reset link..." : "Forgot password?"}
                  </Button>
                </Box>

                <Button
                  type="submit"
                  variant="contained"
                  size="large"
                  disabled={isSubmitting}
                  startIcon={<LoginIcon />}
                  sx={{
                    py: 1.5,
                    borderRadius: 2,
                    fontWeight: 600,
                    fontSize: "1rem",
                  }}
                >
                  {isSubmitting ? "Signing in..." : "Sign In"}
                </Button>
              </Stack>
            </Box>

            {isStudent ? (
              <Typography variant="caption" color="text.secondary" textAlign="center">
                Student accounts are created by CDC. Use the invitation email to set your password, then sign in with your roll number.
              </Typography>
            ) : isMentor ? (
              <Typography variant="caption" color="text.secondary" textAlign="center">
                Mentor accounts are created by CDC. Sign in with the email address CDC registered for you.
              </Typography>
            ) : !isAdmin ? (
              <>
                <Divider>
                  <Typography variant="caption" color="text.secondary">
                    New to the portal?
                  </Typography>
                </Divider>

                <Button
                  component={Link}
                  href="/company/register"
                  variant="outlined"
                  size="large"
                  fullWidth
                  sx={{
                    py: 1.5,
                    borderRadius: 2,
                    fontWeight: 600,
                  }}
                >
                  Register Your Company
                </Button>

                <Button
                  component={Link}
                  href="/auth/login/admin"
                  variant="text"
                  size="small"
                  fullWidth
                  sx={{
                    textTransform: "none",
                    color: "text.secondary",
                    fontWeight: 500,
                    mt: 1,
                    "&:hover": { color: "primary.main" }
                  }}
                >
                  Are you a CDC Admin? Log In Here
                </Button>
              </>
            ) : (
              <>
                <Divider>
                  <Typography variant="caption" color="text.secondary">
                    Are you a Recruiter?
                  </Typography>
                </Divider>

                <Button
                  component={Link}
                  href="/auth/login/recruiter"
                  variant="outlined"
                  size="large"
                  fullWidth
                  sx={{
                    py: 1.5,
                    borderRadius: 2,
                    fontWeight: 600,
                  }}
                >
                  Go to Recruiter Portal
                </Button>
              </>
            )}

            <Typography
              variant="caption"
              color="text.secondary"
              textAlign="center"
            >
              By signing in, you agree to our Terms of Service and Privacy
              Policy
            </Typography>
          </Stack>
        </Paper>

        <Button
          component={Link}
          href="/"
          startIcon={<ArrowBackIcon />}
          sx={{ mt: 2, color: "text.secondary" }}
        >
          Back to Home
        </Button>

        <DesktopDownload sx={{ mt: 1, color: "text.secondary" }} />

        <Typography variant="caption" color="text.secondary" sx={{ mt: 2 }}>
          © 2026 IIT (ISM) Dhanbad. All rights reserved.
        </Typography>
      </Box>
    </Box>
  );
}

export default function LoginPage({ params }) {
  const { type } = use(params);
  return (
    <Suspense fallback={
      <Box sx={{ minHeight: "100vh", display: "flex", alignItems: "center", justifyContent: "center", bgcolor: "grey.50" }}>
        <CircularProgress />
      </Box>
    }>
      <LoginForm type={type} />
    </Suspense>
  );
}
