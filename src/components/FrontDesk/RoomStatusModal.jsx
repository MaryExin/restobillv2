/* eslint-disable react/prop-types */
import { useState } from "react";
import { FaSpinner } from "react-icons/fa";
import { ROOM_STATUSES, ROOM_STATUS_CODES, frontDeskPost } from "./frontDeskUtils";
import { Button, ErrorBox, Label, Modal, Muted, fieldClass, fieldStyle } from "./FrontDeskUi";

const STATUS_HELP = {
  Clean: "Cleaned by housekeeping; ready for a guest.",
  Inspected: "Cleaned and checked by the supervisor; ready for a guest.",
  Dirty: "Needs cleaning (after check-out or a room move). Guests cannot check in.",
  "Out of Order": "Cannot be sold (repairs, maintenance). A reason is required.",
};

/** Change the housekeeping status of one or more rooms. */
const RoomStatusModal = ({ apiHost, rooms, currentStatus, note, onClose, onSaved }) => {
  const [status, setStatus] = useState(
    currentStatus === "Dirty" || currentStatus === "Out of Order" ? "Clean" : "Dirty",
  );
  const [remarks, setRemarks] = useState("");
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState("");

  const submit = async () => {
    if (status === "Out of Order" && remarks.trim().length < 3) {
      setError("Enter the reason the room is out of order.");
      return;
    }
    setBusy(true);
    setError("");
    try {
      const { message } = await frontDeskPost(apiHost, {
        action: "set_room_status",
        room_names: rooms,
        status,
        remarks,
      });
      onSaved(message);
    } catch (err) {
      setError(err.message);
    } finally {
      setBusy(false);
    }
  };

  return (
    <Modal
      title={rooms.length === 1 ? `${rooms[0]} · Room Status` : `${rooms.length} Rooms · Room Status`}
      subtitle={rooms.length > 1 ? rooms.join(", ") : currentStatus ? `Now: ${currentStatus}` : ""}
      onClose={onClose}
      busy={busy}
      width="max-w-lg"
      footer={
        <>
          <Button onClick={onClose} disabled={busy}>Cancel</Button>
          <Button variant="primary" onClick={submit} disabled={busy}>
            {busy ? <FaSpinner className="animate-spin" /> : null} Mark {status}
          </Button>
        </>
      }
    >
      {note ? <ErrorBox message={note} /> : null}
      <div className="grid grid-cols-2 gap-2">
        {ROOM_STATUSES.map((option) => {
          const code = { Clean: "VC", Inspected: "VI", Dirty: "VD", "Out of Order": "OOO" }[option];
          const tone = ROOM_STATUS_CODES[code];
          const active = status === option;
          return (
            <button
              key={option}
              type="button"
              onClick={() => {
                setError("");
                setStatus(option);
              }}
              className="rounded-xl border px-3 py-2.5 text-left transition"
              style={{
                borderColor: active ? tone.color : "var(--app-border)",
                backgroundColor: active ? tone.background : "var(--app-surface)",
              }}
            >
              <span className="block font-[Poppins-SemiBold] text-[13px]" style={{ color: tone.color }}>{option}</span>
              <span className="block font-[Poppins-Regular] text-[11px]" style={{ color: "var(--app-muted-text)" }}>{STATUS_HELP[option]}</span>
            </button>
          );
        })}
      </div>
      <div>
        <Label htmlFor="rs-remarks" hint={status === "Out of Order" ? "required" : "optional"}>Remarks</Label>
        <input
          id="rs-remarks"
          maxLength={300}
          value={remarks}
          onChange={(e) => {
            setError("");
            setRemarks(e.target.value);
          }}
          placeholder={status === "Out of Order" ? "e.g. aircon repair" : "e.g. cleaned by Ana"}
          className={fieldClass}
          style={fieldStyle(false)}
        />
      </div>
      <Muted>Every change is saved in the room status log (Housekeeping tab).</Muted>
      <ErrorBox message={error} />
    </Modal>
  );
};

export default RoomStatusModal;
