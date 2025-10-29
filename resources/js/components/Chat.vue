<template>
  <div class="chat">
    <div class="header">Chat (demo)</div>

    <div class="messages" ref="messagesBox">
      <div v-for="m in messages" :key="m.id" class="message">
        <div class="meta">
          <strong>{{ m.sender_id === userId ? 'You' : 'User ' + m.sender_id }}</strong>
          <small>{{ formatDate(m.created_at) }}</small>
        </div>

        <div class="content">
          <div v-if="m.message && !m.file_attachment">{{ m.message }}</div>

          <div v-if="m.file_url">
            <a :href="m.file_url" target="_blank" rel="noopener">
              <img :src="m.file_url" class="thumb" />
            </a>
            <div v-if="m.message">{{ m.message }}</div>
          </div>

          <div v-if="m.deleted" class="deleted">Message deleted</div>
        </div>

        <div class="actions" v-if="m.sender_id === userId && !m.deleted">
          <button @click="onDelete(m.id)">Delete</button>
        </div>
      </div>
    </div>

    <div class="composer">
      <input v-model="text" placeholder="Type a message" @keydown.enter.exact.prevent="sendMessage" />

      <label class="file-btn">
        📎
        <input type="file" ref="fileInput" @change="onFileChange" accept="image/*" />
      </label>

      <button @click="sendMessage">Send</button>
    </div>

    <div v-if="previewUrl" class="preview">
      <strong>Preview:</strong>
      <img :src="previewUrl" class="preview-img" />
      <button @click="clearPreview">Remove</button>
    </div>
  </div>
</template>

<script>
import axios from "axios";
import socket from "../socket";

export default {
  data() {
    return {
      userId: 1,       // demo: change per client to simulate different users
      receiverId: 2,   // demo: other user
      messages: [],
      text: "",
      file: null,
      previewUrl: null,
    };
  },
  mounted() {
    // Register user socket
    socket.emit("register", this.userId);

    // load messages
    this.fetchMessages();

    // Listen for incoming messages
    socket.on("receiveMessage", (data) => {
      // filter messages for this conversation
      if (
        (data.sender_id === this.userId && data.receiver_id === this.receiverId) ||
        (data.sender_id === this.receiverId && data.receiver_id === this.userId)
      ) {
        // When Node receives the message, it forwards the same payload.
        // If the payload doesn't include file_url (because Laravel created path),
        // we need to re-fetch or rely on optimistic UI.
        this.messages.push(data);
        this.scrollBottom();
      }
    });

    // Listen for deletion events
    socket.on("messageDeleted", ({ message_id }) => {
      const m = this.messages.find(x => x.id === message_id);
      if (m) {
        m.deleted = true;
        m.file_url = null;
        m.message = null;
      }
    });
  },
  methods: {
    async fetchMessages() {
      try {
        const res = await axios.get(`/api/messages/${this.receiverId}`, {
          params: { user_id: this.userId } // demo auth-less
        });
        this.messages = res.data;
        this.scrollBottom();
      } catch (err) {
        console.error(err);
      }
    },
    formatDate(dt) {
      return new Date(dt).toLocaleString();
    },
    onFileChange(e) {
      const f = e.target.files[0];
      if(!f) return;
      this.file = f;
      // preview
      this.previewUrl = URL.createObjectURL(f);
    },
    clearPreview() {
      this.file = null;
      this.previewUrl = null;
      this.$refs.fileInput.value = null;
    },
    async sendMessage() {
      if (!this.text && !this.file) return;

      // Build formData for Laravel endpoint
      const fd = new FormData();
      fd.append("sender_id", this.userId);
      fd.append("receiver_id", this.receiverId);
      if (this.text) fd.append("message", this.text);
      if (this.file) fd.append("file", this.file);

      try {
        // 1) save to Laravel DB (store file)
        const res = await axios.post("/api/messages", fd, {
          headers: { "Content-Type": "multipart/form-data" }
        });

        const saved = res.data;
        // Laravel returns object with file_attachment path and file_url accessor
        // 2) Emit via socket to other clients
        socket.emit("sendMessage", saved);

        // 3) Optimistic UI: push saved message
        this.messages.push(saved);

        this.text = "";
        this.clearPreview();
        this.scrollBottom();

      } catch (err) {
        console.error(err);
      }
    },
    async onDelete(messageId) {
      if (!confirm("Delete this message?")) return;

      try {
        // delete via Laravel
        await axios.delete(`/api/messages/${messageId}`, {
          data: { user_id: this.userId } // if no auth. Otherwise server uses auth
        });

        // notify other clients via socket
        socket.emit("deleteMessage", {
          message_id: messageId,
          sender_id: this.userId,
          receiver_id: this.receiverId
        });

        // locally mark as deleted
        const m = this.messages.find(x => x.id === messageId);
        if (m) {
          m.deleted = true;
          m.file_url = null;
          m.message = null;
        }

      } catch (err) {
        console.error(err);
      }
    },
    scrollBottom() {
      this.$nextTick(() => {
        const el = this.$refs.messagesBox;
        if (el) el.scrollTop = el.scrollHeight;
      });
    }
  }
};
</script>

<style scoped>
.chat { max-width: 700px; margin: 1rem auto; border:1px solid #ddd; padding:1rem; border-radius:6px; }
.header { font-weight:700; margin-bottom:.5rem; }
.messages { height: 400px; overflow-y:auto; border:1px solid #eee; padding:10px; margin-bottom:10px; }
.message { border-bottom:1px dashed #eee; padding:6px 0; }
.meta { display:flex; justify-content:space-between; font-size:0.9rem; color:#666; }
.thumb { max-width:200px; max-height:200px; display:block; margin-top:6px; border-radius:6px; }
.composer { display:flex; gap:8px; align-items:center; }
.composer input[type="text"], .composer input[type="file"] { flex:1; }
.file-btn { display:inline-block; cursor:pointer; }
.preview { margin-top:10px; }
.preview-img { max-width:200px; max-height:200px; display:block; margin-top:6px; }
.deleted { color:#999; font-style:italic; }
.actions button { background:transparent; border:1px solid #d33; color:#d33; padding:4px 8px; border-radius:4px; cursor:pointer;}
</style>
