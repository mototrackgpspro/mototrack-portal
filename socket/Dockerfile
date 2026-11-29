FROM node:16-slim
WORKDIR /app
COPY package*.json ./
RUN npm install --omit=dev
# socket.js is built into the image; it reads ../.env (mounted by docker-compose) and uses /app/node_modules
WORKDIR /app/socket
COPY socket.js ./
CMD ["node", "socket.js"]
