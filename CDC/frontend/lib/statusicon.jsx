import CheckCircleIcon from "@mui/icons-material/CheckCircle";
import PendingIcon from "@mui/icons-material/Pending";
import CancelIcon from "@mui/icons-material/Cancel";
import HourglassEmptyIcon from "@mui/icons-material/HourglassEmpty";

const ICONS = { accepted: CheckCircleIcon, submitted: HourglassEmptyIcon, under_review: PendingIcon, rejected: CancelIcon };

/** The icon shown in a company form's (JNF / INF) status chip; undefined for statuses without one. */
export const statusIcon = (status, fontSize) => {
  const Icon = ICONS[status];
  return Icon ? <Icon fontSize={fontSize} /> : undefined;
};
