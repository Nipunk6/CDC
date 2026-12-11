"use client";

import { useEffect, useState } from "react";
import Link from "next/link";
import { useRouter } from "next/navigation";
import {
  Alert,
  Box,
  Button,
  Card,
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
  Typography,
} from "@mui/material";
import WorkOutlineIcon from "@mui/icons-material/WorkOutline";
import AddIcon from "@mui/icons-material/Add";
import AddBusinessIcon from "@mui/icons-material/AddBusiness";
import SearchIcon from "@mui/icons-material/Search";

import { adminApi } from "@/lib/adminapi";
import { formatDate, formatDateTime, postingStatusLabel, statusColor } from "@/lib/format";

// Postings floated into one placement cycle (cycle detail page, Postings tab). A click anywhere on a row opens the
// job profile; its "Back" then returns here (see lib/backnavigation).
export default function CyclePostings({ cycleId }) {
  const router = useRouter();
  const [postings, setPostings] = useState(null);
  const [error, setError] = useState(null);
  const [search, setSearch] = useState("");

  useEffect(() => {
    adminApi(`/admin/postings?cycle_id=${cycleId}`)
      .then((response) => setPostings(response.postings ?? []))
      .catch((e) => setError(e.message));
  }, [cycleId]);

  const openPosting = (event, id) => {
    if (event.target.closest("a, button")) return; // the profile link handles its own click
    const href = `/admin/postings/${id}`;
    if (event.metaKey || event.ctrlKey) window.open(href, "_blank", "noopener");
    else router.push(href);
  };

  if (error) return <Alert severity="error">{error}</Alert>;
  if (!postings) return <LinearProgress />;

  // "+ Add New Job" (S6.1): the CDC fills a JNF/INF for a company already on the portal, or adds a new company
  // with its first JNF/INF, and returns here to open it.
  const addNewJob = (
    <Stack direction="row" spacing={1} flexWrap="wrap" useFlexGap>
      <Button component={Link} href={`/admin/postings/new?cycle=${cycleId}`} variant="contained" size="small" startIcon={<AddIcon />}>
        Add Job Profile
      </Button>
      <Button component={Link} href={`/admin/postings/new?company=new&cycle=${cycleId}`} variant="outlined" size="small" startIcon={<AddBusinessIcon />}>
        Add New Company
      </Button>
    </Stack>
  );

  if (postings.length === 0) {
    return (
      <Card>
        <CardContent sx={{ textAlign: "center", py: 6 }}>
          <WorkOutlineIcon sx={{ fontSize: 56, color: "text.disabled", mb: 1 }} />
          <Typography variant="h6" gutterBottom>
            No job profiles in this placement yet
          </Typography>
          <Typography color="text.secondary" sx={{ textAlign: "center" }}>
            Accepted JNFs and INFs appear here once an admin opens them for applications in this placement.
          </Typography>
          <Box sx={{ mt: 2 }}>{addNewJob}</Box>
        </CardContent>
      </Card>
    );
  }

  // Company / profile search: the API returns the whole cycle, so filter the loaded list as the admin types.
  const term = search.trim().toLowerCase();
  const shown = term
    ? postings.filter((p) => `${p.company?.name ?? ""} ${p.title ?? ""}`.toLowerCase().includes(term))
    : postings;

  return (
    <Card>
      <Stack direction={{ xs: "column", sm: "row" }} spacing={1.5} justifyContent="space-between" alignItems={{ sm: "center" }} sx={{ px: 2, pt: 2 }}>
        <TextField
          size="small"
          placeholder="Search company or profile"
          value={search}
          onChange={(e) => setSearch(e.target.value)}
          sx={{ width: { xs: "100%", sm: 320 } }}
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
        {addNewJob}
      </Stack>
      <TableContainer>
        <Table size="small">
          <TableHead>
            <TableRow>
              <TableCell>Company</TableCell>
              <TableCell>Profile</TableCell>
              <TableCell>Date of Visit</TableCell>
              <TableCell>Deadline</TableCell>
              <TableCell>Status</TableCell>
              <TableCell align="right">Applicants</TableCell>
            </TableRow>
          </TableHead>
          <TableBody>
            {shown.length === 0 && (
              <TableRow>
                <TableCell colSpan={6} align="center" sx={{ py: 4, color: "text.secondary" }}>
                  No job profile matches &quot;{search.trim()}&quot;.
                </TableCell>
              </TableRow>
            )}
            {shown.map((posting) => (
              <TableRow key={posting.id} hover onClick={(event) => openPosting(event, posting.id)} sx={{ cursor: "pointer" }}>
                <TableCell>{posting.company?.name}</TableCell>
                <TableCell>
                  <Link href={`/admin/postings/${posting.id}`}>{posting.title}</Link>
                  <Typography variant="caption" color="text.secondary" display="block">
                    {posting.form_type.toUpperCase()} · {posting.offer_label}
                  </Typography>
                </TableCell>
                <TableCell sx={{ whiteSpace: "nowrap" }}>{posting.visit_date ? formatDate(posting.visit_date) : "—"}</TableCell>
                <TableCell sx={{ whiteSpace: "nowrap" }}>{formatDateTime(posting.application_deadline)}</TableCell>
                <TableCell>
                  <Chip size="small" variant="outlined" color={statusColor(posting.status)} label={postingStatusLabel(posting)} />
                </TableCell>
                <TableCell align="right">{posting.applied_count}</TableCell>
              </TableRow>
            ))}
          </TableBody>
        </Table>
      </TableContainer>
    </Card>
  );
}
