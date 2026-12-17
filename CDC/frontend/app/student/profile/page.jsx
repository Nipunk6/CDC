"use client";

import { useCallback, useEffect, useState } from "react";
import {
  Alert,
  Avatar,
  Box,
  Button,
  Card,
  CardContent,
  Grid2 as Grid,
  LinearProgress,
  Stack,
  TextField,
  Typography,
} from "@mui/material";
import PhotoCameraIcon from "@mui/icons-material/PhotoCamera";
import LockIcon from "@mui/icons-material/Lock";
import BlockIcon from "@mui/icons-material/Block";

import { studentApi, studentBlobUrl, studentUpload } from "@/lib/studentapi";
import { dash, formatDate, formatDateTime, titleCase } from "@/lib/format";
import { academicExtraFields, formatAcademicExtra } from "@/lib/academicextras";
import VerifiedBadge from "@/components/shared/verifiedbadge";
import { UPLOADS } from "@/lib/constants";

const academicFields = [
  ["Roll number", "roll_no"],
  ["Institute email", "institute_email"],
  ["Programme", "programme"],
  ["Branch", "branch"],
  ["Passout Batch", "graduating_batch"],
  ["CGPA", "current_cgpa"],
  ["Ongoing backlogs", "ongoing_backlogs"],
  ["Total backlogs", "total_backlogs"],
  ["Class X Percentage", "tenth_percent"],
  ["Class XII Percentage", "twelfth_percent"],
  ["Gender", "gender"],
  ["Date of birth", "date_of_birth"],
  ["Social Category", "category"],
  ["PwD", "pwd"],
];

// The CDC verifies every change to these fields and the photo; the new value applies at once meanwhile.
const verificationText = (entry) => {
  if (!entry) return undefined;
  if (entry.status === "verified") return "Verified by the CDC";
  if (entry.status === "rejected") return `Rejected by the CDC: ${entry.remark ?? "please correct this"}`;
  return "Waiting for the CDC to verify";
};

const personalFields = [
  ["personal_email", "Personal email"],
  ["phone", "Contact No."],
  ["home_state", "Home state"],
  ["linkedin_url", "LinkedIn URL"],
  ["github_url", "GitHub URL"],
];

export default function StudentProfilePage() {
  const [student, setStudent] = useState(null);
  const [personal, setPersonal] = useState({});
  const [loading, setLoading] = useState(true);
  const [saving, setSaving] = useState(false);
  const [error, setError] = useState(null);
  const [success, setSuccess] = useState(null);
  const [photoUrl, setPhotoUrl] = useState(null);
  const [photoVersion, setPhotoVersion] = useState(0);

  const load = useCallback(async () => {
    try {
      const profile = await studentApi("/student/profile");
      setStudent(profile.student);
      setPersonal(Object.fromEntries(personalFields.map(([key]) => [key, profile.student?.[key] ?? ""])));
      setError(null);
    } catch (e) {
      setError(e instanceof Error ? e.message : "Failed to load your profile.");
    } finally {
      setLoading(false);
    }
  }, []);

  useEffect(() => {
    void load();
  }, [load]);

  useEffect(() => {
    if (!student?.has_photo) return undefined;
    let url = null;
    studentBlobUrl("/student/profile/photo")
      .then((value) => {
        url = value;
        setPhotoUrl(value);
      })
      .catch(() => setPhotoUrl(null));
    return () => {
      if (url) URL.revokeObjectURL(url);
    };
  }, [student?.has_photo, photoVersion]);

  const savePersonal = async () => {
    setSaving(true);
    setError(null);
    try {
      const body = Object.fromEntries(Object.entries(personal).map(([k, v]) => [k, String(v).trim() || null]));
      const response = await studentApi("/student/profile", { method: "PATCH", body: JSON.stringify(body) });
      setStudent(response.student);
      setSuccess(response.message);
    } catch (e) {
      setError(e instanceof Error ? e.message : "Failed to save.");
    } finally {
      setSaving(false);
    }
  };

  const uploadPhoto = async (file) => {
    if (!file) return;
    const body = new FormData();
    body.append("photo", file);
    try {
      const response = await studentUpload("/student/profile/photo", body);
      setStudent(response.student);
      setPhotoVersion((v) => v + 1);
      setSuccess(response.message);
    } catch (e) {
      setError(e instanceof Error ? e.message : "Photo upload failed.");
    }
  };

  if (loading) return <LinearProgress />;
  if (!student) return <Alert severity="error">{error ?? "Profile not found."}</Alert>;

  const activeBlocks = student.active_blocks ?? [];
  const verificationByField = Object.fromEntries((student.verification ?? []).map((entry) => [entry.field, entry]));

  return (
    <Stack spacing={3}>
      {error && (
        <Alert severity="error" onClose={() => setError(null)}>
          {error}
        </Alert>
      )}
      {success && (
        <Alert severity="success" onClose={() => setSuccess(null)}>
          {success}
        </Alert>
      )}

      <Card>
        <CardContent>
          <Stack direction={{ xs: "column", sm: "row" }} spacing={3} alignItems={{ xs: "center", sm: "center" }}>
            <Box sx={{ position: "relative" }}>
              <Avatar src={photoUrl ?? undefined} sx={{ width: 104, height: 104, fontSize: 40, bgcolor: "primary.main" }}>
                {student.full_name?.[0]}
              </Avatar>
              <Button
                component="label"
                size="small"
                variant="contained"
                sx={{ position: "absolute", bottom: -6, right: -6, minWidth: 0, p: 0.75, borderRadius: "50%" }}
                aria-label="Upload photo"
              >
                <PhotoCameraIcon fontSize="small" />
                <input hidden type="file" accept={UPLOADS.student_photo.accept} onChange={(e) => uploadPhoto(e.target.files?.[0])} />
              </Button>
            </Box>
            <Box sx={{ textAlign: { xs: "center", sm: "left" } }}>
              <Typography variant="h5" fontWeight={700}>
                {student.full_name}{" "}
                <VerifiedBadge
                  verified={student.is_verified}
                  size={22}
                  verifiedText="Your profile is verified by the CDC"
                  unverifiedText="Some of your details or resumes are waiting for the CDC's check, or need a correction"
                />
              </Typography>
              <Typography color="text.secondary">
                {student.roll_no} · {student.branch}
              </Typography>
              <Typography variant="body2" color="text.secondary">
                {student.programme} · Batch {student.graduating_batch}
              </Typography>
              {verificationByField.photo && (
                <Typography
                  variant="caption"
                  component="div"
                  color={verificationByField.photo.status === "rejected" ? "error" : "text.secondary"}
                  sx={{ wordBreak: "break-word" }}
                >
                  Photo: {verificationText(verificationByField.photo)}
                </Typography>
              )}
              {student.last_login && (
                <Typography variant="caption" color="text.secondary" component="div" sx={{ mt: 0.5 }}>
                  Last login: {formatDateTime(student.last_login.at)} from {student.last_login.ip}
                  {student.previous_login ? ` · Before that: ${formatDateTime(student.previous_login.at)} from ${student.previous_login.ip}` : ""}
                </Typography>
              )}
            </Box>
          </Stack>
        </CardContent>
      </Card>

      {activeBlocks.length > 0 && (
        <Alert severity="warning" icon={<BlockIcon />}>
          {activeBlocks.map((block) => (
            <div key={block.id}>{block.message}</div>
          ))}
        </Alert>
      )}

      <Card>
        <CardContent>
          <Stack direction="row" spacing={1} alignItems="center" sx={{ mb: 0.5 }}>
            <LockIcon fontSize="small" color="action" />
            <Typography variant="h6" fontWeight={700}>
              Academic record
            </Typography>
          </Stack>
          <Typography variant="body2" color="text.secondary" sx={{ mb: 2 }}>
            Synced from institute records — contact CDC for corrections.
          </Typography>
          <Grid container spacing={2}>
            {academicFields.map(([label, key]) => (
              <Grid key={key} size={{ xs: 6, md: 4 }}>
                <Typography variant="caption" color="text.secondary">
                  {label}
                </Typography>
                <Typography variant="body2" fontWeight={500} sx={{ wordBreak: "break-word" }}>
                  {key === "date_of_birth"
                    ? formatDate(student[key])
                    : typeof student[key] === "boolean"
                      ? student[key]
                        ? "Yes"
                        : "No"
                      : key === "gender"
                        ? titleCase(student[key])
                        : dash(student[key])}
                </Typography>
              </Grid>
            ))}
            {/* S4.6: CDC-entered academic extras, read-only for the student. */}
            {academicExtraFields.map(([label, key]) => (
              <Grid key={key} size={{ xs: 6, md: 4 }}>
                <Typography variant="caption" color="text.secondary">
                  {label}
                </Typography>
                <Typography variant="body2" fontWeight={500} sx={{ wordBreak: "break-word" }}>
                  {formatAcademicExtra(student, key)}
                </Typography>
              </Grid>
            ))}
          </Grid>
        </CardContent>
      </Card>

      <Card>
        <CardContent>
          <Typography variant="h6" fontWeight={700} gutterBottom>
            Personal details
          </Typography>
          <Grid container spacing={2}>
            {personalFields.map(([key, label]) => (
              <Grid key={key} size={{ xs: 12, sm: 6 }}>
                <TextField
                  fullWidth
                  size="small"
                  label={label}
                  value={personal[key] ?? ""}
                  onChange={(event) => setPersonal((prev) => ({ ...prev, [key]: event.target.value }))}
                  error={verificationByField[key]?.status === "rejected"}
                  helperText={verificationText(verificationByField[key])}
                />
              </Grid>
            ))}
          </Grid>
          <Stack direction="row" justifyContent="flex-end" sx={{ mt: 2 }}>
            <Button variant="contained" onClick={savePersonal} disabled={saving}>
              {saving ? "Saving..." : "Save"}
            </Button>
          </Stack>
        </CardContent>
      </Card>

    </Stack>
  );
}
