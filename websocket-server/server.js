const express = require("express");
const http = require("http");
const { Server } = require("socket.io");
const cors = require("cors");
const app = express();

app.use(cors({
  origin: [
    "http://127.0.0.1:8000", // Laravel
    "http://localhost:5173", // Vite
  ],
  methods: ["GET", "POST"],
  credentials: true,
}));

const server = http.createServer(app);

const io = new Server(server, {
  cors: {
    origin: [
      "http://127.0.0.1:8000",
      "http://localhost:5173"
    ],
    methods: ["GET", "POST"],
    credentials: true,
  },
  pingTimeout: 100000,
  pingInterval: 50000,
});

let users = {};   // map userId -> socketId
const groups = {};

io.on("connection", (socket) => {
  console.log("socket connected:", socket.id);

  socket.on("register", (userId) => {
    console.log("User registered:", userId, socket.id);
    users[userId] = socket.id;
  });

  socket.on("joinGroup", ({ user_id, group_id }) => {
    socket.join(group_id);
    if(!groups[group_id]) groups[group_id] = [];
    if(!groups[group_id].includes(user_id)) groups[group_id].push(user_id);
    users[user_id] = socket.id;
    console.log(`${user_id} joined ${group_id}`);
  });

  // sendMessage expects { sender_id, receiver_id, message, file_attachment }
  socket.on("sendMessage", (data) => {
    const { sender_id, receiver_id } = data;
    // Emit back to sender and to receiver if online
    if (users[sender_id]) {
      io.to(users[sender_id]).emit("receiveMessage", data);
    }
    if (users[receiver_id]) {
      io.to(users[receiver_id]).emit("receiveMessage", data);
    }
    // you can also broadcast to a group room: socket.to('group_chat_1').emit(...)
  });

  // message deleted
  socket.on("deleteMessage", (data) => {
    // data = { message_id, sender_id, receiver_id }
    const { sender_id, receiver_id, message_id } = data;
    if (users[sender_id]) io.to(users[sender_id]).emit("messageDeleted", { message_id });
    if (users[receiver_id]) io.to(users[receiver_id]).emit("messageDeleted", { message_id });
  });

  socket.on("disconnect", () => {
    // remove user mapping
    for (let uid in users) {
      if (users[uid] === socket.id) delete users[uid];
    }
    console.log("socket disconnected:", socket.id);
  });
});

server.listen(3001, () => {
  console.log("WebSocket server running on port 3001");
});
