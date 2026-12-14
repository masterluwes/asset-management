"use strict";

const sampleRooms = [
  {
    number: "101",
    floor: "Floor 1",
    type: "Standard Queen",
    equipment: ["TV", "RC", "AC"],
  },
  {
    number: "102",
    floor: "Floor 1",
    type: "Standard Twin",
    equipment: ["TV", "RC", "AC", "KT"],
  },
  {
    number: "103",
    floor: "Floor 1",
    type: "Deluxe Queen",
    equipment: ["TV", "RC", "AC", "FR"],
  },
  {
    number: "201",
    floor: "Floor 2",
    type: "Deluxe King",
    equipment: ["TV", "RC", "AC", "FR", "KT"],
  },
  {
    number: "202",
    floor: "Floor 2",
    type: "Junior Suite",
    equipment: ["TV", "RC", "AC", "FR", "SF"],
  },
];
const sampleEquipment = {
  TV: ["Smart TV", "Entertainment"],
  RC: ["TV remote", "Accessories"],
  AC: ["Aircon", "Climate control"],
  KT: ["Electric kettle", "Appliances"],
  FR: ["Mini fridge", "Appliances"],
  SF: ["Room safe", "Security"],
};
const sampleRepairs = [
  {tag:"102-AC-01", issue:"Fan runs, but the room does not cool.", stage:"Assigned"},
  {tag:"201-FR-01", issue:"Fridge does not maintain its temperature.", stage:"In Progress"},
];
const sampleAssets = sampleRooms.flatMap((room) =>
  room.equipment.map((code) => ({
    tag: room.number + "-" + code + "-01",
    room,
    name: sampleEquipment[code][0],
    category: sampleEquipment[code][1],
    status: sampleRepairs.some(r=>r.tag===room.number+"-"+code+"-01") ? "For Maintenance" : "Deployed",
    condition: sampleRepairs.some(r=>r.tag===room.number+"-"+code+"-01") ? "Defective" : "Working",
  }))
);
