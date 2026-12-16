"use client";

import { Suspense, useEffect, useState } from "react";
import Link from "next/link";
import { useSearchParams } from "next/navigation";
import {
  Alert,
  Avatar,
  Box,
  Button,
  Card,
  CardContent,
  Chip,
  FormControl,
  LinearProgress,
  MenuItem,
  Paper,
  Select,
  Stack,
  Table,
  TableBody,
  TableCell,
  TableContainer,
  TableHead,
  TableRow,
  Tooltip,
  Typography,
  Accordion,
  AccordionSummary,
  AccordionDetails,
} from "@mui/material";
import ExpandMoreIcon from "@mui/icons-material/ExpandMore";
import ArrowBackIcon from "@mui/icons-material/ArrowBack";
import SchoolIcon from "@mui/icons-material/School";
import WorkIcon from "@mui/icons-material/Work";
import VisibilityIcon from "@mui/icons-material/Visibility";
import FilterListIcon from "@mui/icons-material/FilterList";
import DownloadIcon from "@mui/icons-material/Download";
import { adminApi, adminDownload } from "@/lib/adminapi";
import { statusColor } from "@/lib/statuscolors";
import { statusIcon } from "@/lib/statusicon";
import { formatDate } from "@/lib/format";

/** What differs between the two queues; everything else is shared. */
const KINDS = {
  jnf: { icon: WorkIcon, color: "primary", formName: "Job Notification Forms", titleHeader: "Job Title", titleField: "job_title" },
  inf: { icon: SchoolIcon, color: "secondary", formName: "Internship Notification Forms", titleHeader: "Internship Title", titleField: "internship_title" },
};

function FormQueueContent({ kind }) {
  const k = KINDS[kind];
  const label = kind.toUpperCase();
  const KindIcon = k.icon;
  const searchParams = useSearchParams();
  const initialStatus = searchParams.get("status") || "all";
  const [forms, setForms] = useState([]);
  const [status, setStatus] = useState(initialStatus);
  const [selectedYear, setSelectedYear] = useState("all");
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState(null);

  useEffect(() => {
    const run = async () => {
      setLoading(true);
      setError(null);

      const query = status === "all" ? "?status=all" : (status === "pending" ? "" : `?status=${encodeURIComponent(status)}`);

      try {
        const response = await adminApi(`/admin/${kind}s${query}`);
        setForms(response[`${kind}s`]);
      } catch (e) {
        setError(e instanceof Error ? e.message : `Failed to load ${label} queue.`);
      } finally {
        setLoading(false);
      }
    };

    void run();
  }, [status, kind, label]);

  const handleStatusChange = (event) => {
    setStatus(event.target.value);
  };

  const currentYear = new Date().getFullYear();
  const staticYears = Array.from({ length: 4 }, (_, i) => String(currentYear + i));
  const existingYears = forms.map((form) => form.graduating_batch).filter((b) => !!b && b !== "Unknown Batch");
  const availableYears = Array.from(new Set([...staticYears, ...existingYears])).sort((a, b) => b.localeCompare(a));

  const filteredForms = forms.filter(form => {
    if (selectedYear === "all") return true;
    return (form.graduating_batch || "Unknown Batch") === selectedYear;
  });

  const groupedForms = filteredForms.reduce((acc, form) => {
    const batch = form.graduating_batch || "Unknown Batch";
    if (!acc[batch]) {
      acc[batch] = [];
    }
    acc[batch].push(form);
    return acc;
  }, {});

  // Sort batches descending
  const sortedBatches = Object.keys(groupedForms).sort((a, b) => b.localeCompare(a));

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
            <Avatar sx={{ width: 48, height: 48, bgcolor: "background.paper", color: `${k.color}.main`, border: 1, borderColor: "divider" }}>
              <KindIcon />
            </Avatar>
            <Box>
              <Typography variant="h5" fontWeight={700}>
                {`${label} Review Queue`}
              </Typography>
              <Typography variant="body2" color="text.secondary">
                {`Review and manage ${k.formName}`}
              </Typography>
            </Box>
          </Stack>
          <Button
            component={Link}
            href="/admin"
            variant="outlined"
            startIcon={<ArrowBackIcon />}
           
          >
            Back to Dashboard
          </Button>
        </Stack>
      </Paper>

      {/* Filter */}
      <Paper sx={{ p: 2, mb: 3 }}>
        <Stack direction={{ xs: "column", sm: "row" }} spacing={2} alignItems={{ sm: "center" }} flexWrap="wrap" useFlexGap>
          <Stack direction="row" spacing={1} alignItems="center">
            <FilterListIcon color={k.color} />
            <Typography variant="subtitle2">Filter by Year:</Typography>
          </Stack>
          <FormControl size="small" sx={{ minWidth: 150 }}>
            <Select value={selectedYear} onChange={(e) => setSelectedYear(e.target.value)} displayEmpty>
              <MenuItem value="all">All Years</MenuItem>
              <MenuItem value="Unknown Batch">Unknown Batch</MenuItem>
              {availableYears.map((year) => (
                <MenuItem key={year} value={year}>{`Batch of ${year}`}</MenuItem>
              ))}
            </Select>
          </FormControl>

          <Stack direction="row" spacing={1} alignItems="center" sx={{ ml: { sm: 2 } }}>
            <FilterListIcon color={k.color} />
            <Typography variant="subtitle2">Filter by Status:</Typography>
          </Stack>
          <FormControl size="small" sx={{ minWidth: 250 }}>
            <Select value={status} onChange={handleStatusChange} displayEmpty>
              <MenuItem value="all">All Statuses</MenuItem>
              <MenuItem value="pending">📋 Pending Queue (submitted + under_review)</MenuItem>
              <MenuItem value="submitted">⏳ Submitted</MenuItem>
              <MenuItem value="under_review">🔍 Under Review</MenuItem>
              <MenuItem value="accepted">✅ Accepted</MenuItem>
              <MenuItem value="rejected">❌ Rejected</MenuItem>
              <MenuItem value="draft">📝 Draft</MenuItem>
            </Select>
          </FormControl>
          <Chip label={`${filteredForms.length} results`} color={k.color} variant="outlined" sx={{ ml: 'auto !important' }} />
        </Stack>
      </Paper>

      {error && <Alert severity="error" sx={{ mb: 2 }}>{error}</Alert>}

      {loading ? (
        <Box sx={{ py: 4 }}>
          <LinearProgress color={k.color} />
          <Typography textAlign="center" mt={2}>{`Loading ${label}s...`}</Typography>
        </Box>
      ) : forms.length === 0 ? (
        <Card>
          <CardContent>
            <Box textAlign="center" py={4}>
              <Typography color="text.secondary" mb={2}>
                {`No ${label} submissions found for the selected filter.`}
              </Typography>
            </Box>
          </CardContent>
        </Card>
      ) : (
        <Box>
          {sortedBatches.map((batch) => (
            <Accordion key={batch} defaultExpanded sx={{ mb: 2, '&:before': { display: 'none' }, boxShadow: 1, borderRadius: 1 }}>
              <AccordionSummary expandIcon={<ExpandMoreIcon />} sx={{ bgcolor: 'grey.50', borderRadius: 1 }}>
                <Stack direction="row" spacing={2} alignItems="center">
                  <Typography variant="subtitle1" fontWeight={600}>
                    {batch === "Unknown Batch" ? batch : `Batch of ${batch}`}
                  </Typography>
                  <Chip label={groupedForms[batch].length} size="small" color={k.color} sx={{ height: 20 }} />
                </Stack>
              </AccordionSummary>
              <AccordionDetails sx={{ p: 0 }}>
                <TableContainer sx={{ overflowX: "auto" }}>
                  <Table>
                    <TableHead>
                      <TableRow>
                        <TableCell sx={{ width: "25%" }}>{k.titleHeader}</TableCell>
                        <TableCell sx={{ width: "25%" }}>Company</TableCell>
                        <TableCell sx={{ width: "15%" }}>Status</TableCell>
                        <TableCell sx={{ width: "12%" }}>Submitted</TableCell>
                        <TableCell sx={{ width: "13%" }}>Last Updated</TableCell>
                        <TableCell align="right" sx={{ width: "10%" }}>Action</TableCell>
                      </TableRow>
                    </TableHead>
                    <TableBody>
                      {groupedForms[batch].map((form) => (
                        <TableRow key={form.id} hover>
                          <TableCell>
                            <Typography variant="body2" fontWeight={500}>
                              {form[k.titleField]}
                            </Typography>
                          </TableCell>
                          <TableCell>
                            <Stack direction="row" spacing={1} alignItems="center">
                              <Avatar
                                src={form.company?.logo_url || undefined}
                                alt={form.company?.name || "Logo"}
                                sx={{ width: 24, height: 24, bgcolor: "grey.200", fontSize: "0.75rem" }}
                              >
                                {form.company?.name ? form.company.name.charAt(0).toUpperCase() : "-"}
                              </Avatar>
                              <Typography variant="body2" color="text.secondary">
                                {form.company?.name ?? "-"}
                              </Typography>
                            </Stack>
                          </TableCell>
                          <TableCell>
                            <Stack direction="row" spacing={0.5} alignItems="center" flexWrap="nowrap">
                              <Chip
                                icon={statusIcon(form.status, "small")}
                                label={form.status.replace("_", " ")}
                                size="small"
                                color={statusColor(form.status)}
                                variant="outlined"
                              />
                              {form.review_marked && (
                                <Chip label="Marked for review" size="small" color="warning" variant="outlined" />
                              )}
                              {form.status === "submitted" && form.edit_access_requested_at && (
                                <Chip label="EDIT ACCESS REQUIRED" size="small" color="error" variant="filled" sx={{ fontWeight: 700, fontSize: '0.75rem' }} />
                              )}
                            </Stack>
                          </TableCell>
                          <TableCell>
                            <Typography variant="caption" color="text.secondary">
                              {formatDate(form.created_at)}
                            </Typography>
                          </TableCell>
                          <TableCell>
                            <Typography variant="caption" color="text.secondary">
                              {formatDate(form.updated_at)}
                            </Typography>
                          </TableCell>
                          <TableCell align="right">
                            <Stack direction="row" spacing={1} justifyContent="flex-end">
                              {form.status === "accepted" && (
                                <Tooltip title="Download CSV">
                                  <Button
                                    size="small"
                                    variant="outlined"
                                    color={k.color}
                                    startIcon={<DownloadIcon />}
                                    onClick={() => void adminDownload(`/admin/${kind}s/${form.id}/csv`, `accepted-${kind}-${form.id}.csv`)}
                                  >
                                    CSV
                                  </Button>
                                </Tooltip>
                              )}
                              <Tooltip title={`Review ${label}`}>
                                <Button
                                  component={Link}
                                  href={`/admin/${kind}s/${form.id}`}
                                  size="small"
                                  variant="contained"
                                  color={k.color}
                                  startIcon={<VisibilityIcon />}
                                  onClick={(event) => {
                                    if (form.status === "draft") {
                                      return;
                                    }
                                    const confirmed = window.confirm(`Open this ${label} for review?`);
                                    if (!confirmed) {
                                      event.preventDefault();
                                    }
                                  }}
                                >
                                  Review
                                </Button>
                              </Tooltip>
                            </Stack>
                          </TableCell>
                        </TableRow>
                      ))}
                    </TableBody>
                  </Table>
                </TableContainer>
              </AccordionDetails>
            </Accordion>
          ))}
        </Box>
      )}
    </Box>
  );
}

/** The admin review queue for one kind of company form: kind is "jnf" or "inf". */
export default function FormQueue({ kind }) {
  return (
    <Suspense fallback={
      <Box sx={{ py: 4 }}>
        <LinearProgress color={KINDS[kind].color} />
        <Typography textAlign="center" mt={2}>Loading...</Typography>
      </Box>
    }>
      <FormQueueContent kind={kind} />
    </Suspense>
  );
}
