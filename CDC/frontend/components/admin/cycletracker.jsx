"use client";

import { useEffect, useMemo, useState } from "react";
import Link from "next/link";
import { useRouter } from "next/navigation";
import {
  Alert,
  Box,
  Card,
  CardActionArea,
  CardContent,
  Chip,
  InputAdornment,
  LinearProgress,
  Stack,
  Table,
  TableBody,
  TableCell,
  TableContainer,
  TableHead,
  TableRow,
  TextField,
  Tooltip,
  Typography,
} from "@mui/material";
import SearchIcon from "@mui/icons-material/Search";

import TemplateDownloadButton from "@/components/admin/templatedownloadbutton";
import { adminApi } from "@/lib/adminapi";
import { formatDate, formatDateTime } from "@/lib/format";

const STAGE_COLOR = {
  scheduled: "default",
  applications_open: "info",
  applications_closed: "warning",
  in_selection: "primary",
  completed: "success",
  cancelled: "error",
};

const ROUND_COLOR = { completed: "success.main", ongoing: "primary.main", pending: "action.disabled" };

// Placement Tracker tab (owner request 2026-12-11): the recruitment stage of every company's job profile in this
// placement, built from the job profiles themselves (read-only, nothing to update by hand). Click a stage count to
// filter; click a row to open the job profile.
export default function CycleTracker({ cycleId, cycleName }) {
  const router = useRouter();
  const [data, setData] = useState(null);
  const [error, setError] = useState(null);
  const [downloadError, setDownloadError] = useState(null); // kept apart so a failed download does not hide the tracker
  const [stage, setStage] = useState("");
  const [search, setSearch] = useState("");

  useEffect(() => {
    adminApi(`/admin/placement-cycles/${cycleId}/tracker`)
      .then(setData)
      .catch((e) => setError(e instanceof Error ? e.message : "Could not load the tracker."));
  }, [cycleId]);

  const rows = useMemo(() => {
    const term = search.trim().toLowerCase();
    return (data?.rows ?? []).filter(
      (r) => (!stage || r.stage === stage) && (!term || `${r.company?.name ?? ""} ${r.title}`.toLowerCase().includes(term))
    );
  }, [data, stage, search]);

  if (error) return <Alert severity="error">{error}</Alert>;
  if (!data) return <LinearProgress />;

  const { summary, stages } = data;

  const openPosting = (event, id) => {
    if (event.target.closest("a, button")) return;
    const href = `/admin/postings/${id}`;
    if (event.metaKey || event.ctrlKey) window.open(href, "_blank", "noopener");
    else router.push(href);
  };

  return (
    <Stack spacing={2}>
      {downloadError && (
        <Alert severity="error" onClose={() => setDownloadError(null)}>
          {downloadError}
        </Alert>
      )}
      <Typography variant="body2" color="text.secondary">
        {summary.companies} compan{summary.companies === 1 ? "y" : "ies"} · {summary.job_profiles} job profile(s) · {summary.applications} application(s) ·{" "}
        {summary.offers} offer(s). Updated automatically from each job profile.
      </Typography>

      {/* Stage counts, in recruitment order; a click filters the table. */}
      <Box sx={{ display: "grid", gap: 1.5, gridTemplateColumns: { xs: "repeat(2, 1fr)", sm: "repeat(3, 1fr)", lg: "repeat(6, 1fr)" } }}>
        {stages.map((s) => {
          const active = stage === s.key;
          return (
            <Card key={s.key} variant="outlined" sx={{ borderColor: active ? "primary.main" : undefined, borderWidth: active ? 2 : 1 }}>
              <CardActionArea onClick={() => setStage(active ? "" : s.key)} aria-pressed={active}>
                <CardContent sx={{ py: 1.5 }}>
                  <Typography variant="h5" fontWeight={700}>
                    {summary.by_stage[s.key] ?? 0}
                  </Typography>
                  <Typography variant="caption" color="text.secondary">
                    {s.label}
                  </Typography>
                </CardContent>
              </CardActionArea>
            </Card>
          );
        })}
      </Box>

      <Card>
        <Stack direction={{ xs: "column", sm: "row" }} spacing={1.5} justifyContent="space-between" alignItems={{ sm: "center" }} sx={{ px: 2, pt: 2 }}>
          <Stack direction="row" spacing={1} alignItems="center" sx={{ flexWrap: "wrap" }} useFlexGap>
            <TextField
              size="small"
              placeholder="Search company or profile"
              value={search}
              onChange={(e) => setSearch(e.target.value)}
              sx={{ width: { xs: "100%", sm: 300 } }}
              slotProps={{
                input: {
                  startAdornment: (
                    <InputAdornment position="start">
                      <SearchIcon fontSize="small" />
                    </InputAdornment>
                  ),
                },
              }}
            />
            {stage && (
              <Chip label={`Stage: ${stages.find((s) => s.key === stage)?.label}`} onDelete={() => setStage("")} color="primary" variant="outlined" />
            )}
          </Stack>
          <TemplateDownloadButton
            label="Download Excel"
            path={`/admin/placement-cycles/${cycleId}/tracker/export`}
            fileName={`tracker-${(cycleName ?? cycleId).toString().toLowerCase().replace(/[^a-z0-9]+/g, "-")}.xlsx`}
            onError={setDownloadError}
            variant="outlined"
            size="small"
          />
        </Stack>
        <TableContainer>
          <Table size="small">
            <TableHead>
              <TableRow>
                <TableCell>Company</TableCell>
                <TableCell>Job profile</TableCell>
                <TableCell>Current stage</TableCell>
                <TableCell>Selection stages</TableCell>
                <TableCell align="right">Applicants</TableCell>
                <TableCell align="right">Shortlisted</TableCell>
                <TableCell align="right">Offers</TableCell>
                <TableCell>Last activity</TableCell>
              </TableRow>
            </TableHead>
            <TableBody>
              {rows.length === 0 && (
                <TableRow>
                  <TableCell colSpan={8} align="center" sx={{ py: 4, color: "text.secondary" }}>
                    {data.rows.length === 0 ? "No job profiles in this placement yet." : "No job profile matches the filter."}
                  </TableCell>
                </TableRow>
              )}
              {rows.map((r) => (
                <TableRow key={r.id} hover onClick={(event) => openPosting(event, r.id)} sx={{ cursor: "pointer" }}>
                  <TableCell sx={{ fontWeight: 600 }}>{r.company?.name ?? "—"}</TableCell>
                  <TableCell>
                    <Link href={`/admin/postings/${r.id}`}>{r.title}</Link>
                    <Typography variant="caption" color="text.secondary" display="block">
                      {r.form_type.toUpperCase()} · {r.offer_label}
                    </Typography>
                  </TableCell>
                  <TableCell>
                    <Chip size="small" color={STAGE_COLOR[r.stage]} variant={r.stage === "completed" ? "filled" : "outlined"} label={r.stage_label} />
                    <Typography variant="caption" color="text.secondary" display="block" sx={{ mt: 0.5 }}>
                      {r.stage === "scheduled" && `Opens ${formatDateTime(r.scheduled_open_at)}`}
                      {r.stage === "applications_open" && `Apply by ${formatDateTime(r.application_deadline)}`}
                      {r.stage !== "scheduled" && r.stage !== "applications_open" && r.visit_date && `Visit ${formatDate(r.visit_date)}`}
                    </Typography>
                  </TableCell>
                  <TableCell>
                    {r.rounds.length === 0 ? (
                      <Typography variant="caption" color="text.secondary">
                        No stages
                      </Typography>
                    ) : (
                      <Stack direction="row" spacing={0.5} alignItems="center">
                        {r.rounds.map((round) => (
                          <Tooltip key={round.id} title={`${round.name}: ${round.status}${round.status === "completed" ? ` · ${round.shortlisted} shortlisted` : ""}`}>
                            <Box
                              aria-label={`${round.name}: ${round.status}`}
                              sx={{ width: 22, height: 8, borderRadius: 4, bgcolor: ROUND_COLOR[round.status] ?? "action.disabled" }}
                            />
                          </Tooltip>
                        ))}
                        <Typography variant="caption" color="text.secondary" sx={{ pl: 0.5, whiteSpace: "nowrap" }}>
                          {r.rounds.filter((x) => x.status === "completed").length}/{r.rounds.length}
                        </Typography>
                      </Stack>
                    )}
                  </TableCell>
                  <TableCell align="right">{r.applied_count}</TableCell>
                  <TableCell align="right">{r.shortlisted_count ?? "—"}</TableCell>
                  <TableCell align="right">{r.offers_count}</TableCell>
                  <TableCell sx={{ whiteSpace: "nowrap" }}>{formatDateTime(r.last_activity_at)}</TableCell>
                </TableRow>
              ))}
            </TableBody>
          </Table>
        </TableContainer>
      </Card>
    </Stack>
  );
}
