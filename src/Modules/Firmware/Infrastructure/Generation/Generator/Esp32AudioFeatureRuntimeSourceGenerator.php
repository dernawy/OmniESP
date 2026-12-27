<?php

declare(strict_types=1);

namespace App\Modules\Firmware\Infrastructure\Generation\Generator;

use App\Modules\Firmware\Domain\Enum\FirmwareTargetType;
use App\Modules\Firmware\Domain\ValueObject\FirmwareGenerationConfiguration;
use App\Modules\Firmware\Domain\ValueObject\FirmwareGenerationSnapshot;
use App\Modules\Firmware\Domain\ValueObject\FirmwareSourceFile;
use DomainException;

final readonly class Esp32AudioFeatureRuntimeSourceGenerator
{
    private const INTERNET_RADIO = 'INTERNET_RADIO';
    private const MP3_PLAYER = 'MP3_PLAYER';

    /**
     * @return iterable<FirmwareSourceFile>
     */
    public function generate(FirmwareGenerationConfiguration $configuration, FirmwareGenerationSnapshot $snapshot,): iterable {

        $this->assertSupportedTarget($configuration);

        $features = $snapshot->toArray()['features'] ?? [];

        if (!is_array($features) || !array_is_list($features)) {
            throw new DomainException('The generation snapshot features must be a list.');
        }

        $selected = [];

        foreach ($features as $feature) {

            if (!is_array($feature)) {
                throw new DomainException('The generation snapshot contains an invalid feature entry.');
            }

            $code = $feature['feature_code'] ?? null;

            if (!is_string($code) || trim($code) === '') {
                throw new DomainException('The generation snapshot contains a feature without a valid code.');
            }

            if (in_array($code, [self::INTERNET_RADIO, self::MP3_PLAYER], true)) {
                $selected[$code] = true;
            }
        }

        if ($selected === []) {
            return;
        }

        $projectName = $configuration->options['project_name'] ?? 'omni_esp';

        if (!is_string($projectName) || preg_match('/^[A-Za-z0-9_-]{1,48}$/D', $projectName) !== 1) {
            throw new DomainException('The generated project name is invalid.');
        }

        $directory = 'lib/OmniGeneratedAudio/src/omni/features';

        if (isset($selected[self::INTERNET_RADIO])) {
            yield new FirmwareSourceFile('lib/OmniGeneratedAudio/src/omni/features/internet_radio.hpp', $this->internetRadioHeader(),);

            yield new FirmwareSourceFile($directory . '/internet_radio.cpp', $this->internetRadioSource(),);
        }

        if (isset($selected[self::MP3_PLAYER])) {
            yield new FirmwareSourceFile('lib/OmniGeneratedAudio/src/omni/features/mp3_player.hpp', $this->mp3PlayerHeader(),);

            yield new FirmwareSourceFile($directory . '/mp3_player.cpp', $this->mp3PlayerSource(),);
        }
    }

    private function assertSupportedTarget(FirmwareGenerationConfiguration $configuration,): void {

        if ($configuration->targetType !== FirmwareTargetType::MCU || $configuration->platformCode !== 'esp32' || $configuration->targetCode !== 'esp32' || $configuration->toolchainCode !== 'platformio' || $configuration->frameworkCode !== 'arduino') {
            throw new DomainException('Audio feature runtime generation currently supports ESP32 Arduino with PlatformIO only.',);
        }
    }

    private function internetRadioHeader(): string
    {
        return <<<'CPP'
        #pragma once

        #include <omni/features/feature_runtime.hpp>

        namespace OmniESP {
        namespace Features {
        namespace InternetRadio {

        class Runtime final : public FeatureRuntime {
        public:
            bool begin() override;
            void update() override;
            void stop() override;
            bool isReady() const override;

        private:
            bool started_ = false;
            unsigned long lastConnectAttemptMs_ = 0;
        };

        } // namespace InternetRadio
        } // namespace Features
        } // namespace OmniESP

        CPP;
    }

    private function internetRadioSource(): string
    {
        return <<<'CPP'
        #include <Audio.h>
        #include <WiFi.h>

        #include <omni/audio/audio_engine.hpp>
        #include <omni/features/internet_radio.hpp>
        #include <omni/features/internet_radio_config.hpp>

        namespace OmniESP {
        namespace Features {
        namespace InternetRadio {

        bool Runtime::begin()
        {
            if (WiFi.status() != WL_CONNECTED) {
                started_ = false;
                return false;
            }

            lastConnectAttemptMs_ = millis();
            started_ = OmniESP::Audio::audioEngine().connecttohost(
                OmniESP::Features::InternetRadio::STREAM_URL
            );

            return started_;
        }

        void Runtime::update()
        {
            if (WiFi.status() != WL_CONNECTED) {
                if (started_) {
                    OmniESP::Audio::audioEngine().stopSong();
                }

                started_ = false;
                return;
            }

            if (started_ && OmniESP::Audio::audioEngine().isRunning()) {
                return;
            }

            const unsigned long now = millis();

            if (
                lastConnectAttemptMs_ != 0
                && now - lastConnectAttemptMs_ < 5000UL
            ) {
                return;
            }

            lastConnectAttemptMs_ = now;
            started_ = OmniESP::Audio::audioEngine().connecttohost(
                OmniESP::Features::InternetRadio::STREAM_URL
            );
        }

        void Runtime::stop()
        {
            OmniESP::Audio::audioEngine().stopSong();
            started_ = false;
            lastConnectAttemptMs_ = 0;
        }

        bool Runtime::isReady() const
        {
            return started_ && OmniESP::Audio::audioEngine().isRunning();
        }

        } // namespace InternetRadio
        } // namespace Features
        } // namespace OmniESP

        CPP;
    }

    private function mp3PlayerHeader(): string
    {
        return <<<'CPP'
            #pragma once

            #include <Arduino.h>

            #include <cstddef>
            #include <vector>

            #include <omni/features/feature_runtime.hpp>

            namespace OmniESP {
            namespace Features {
            namespace Mp3Player {

            class Runtime final : public FeatureRuntime {
            public:
                bool begin() override;
                void update() override;
                void stop() override;
                bool isReady() const override;

                bool refreshFileList();

                std::size_t fileCount() const;

                String filePath(std::size_t index) const;

                String fileName(std::size_t index) const;

                bool play(const char* filePath);

                bool play(std::size_t index);

                bool next();

                bool previous();

                int currentIndex() const;

                bool pauseResume();

            private:
                bool sessionOpen_ = false;
                bool serverAvailable_ = false;
                bool recoveryPending_ = false;
                bool playing_ = false;
                int currentIndex_ = -1;
                unsigned long lastRecoveryAttemptMs_ = 0;

                std::vector<String> files_;

                bool serverStatusReady(const String& response) const;
                void handleConnectionLoss();
            };

            } // namespace Mp3Player
            } // namespace Features
            } // namespace OmniESP

            CPP;
    }

    private function mp3PlayerSource(): string
    {
        return <<<'CPP'
        #include <Arduino.h>
        #include <Audio.h>
        #include <HTTPClient.h>
        #include <WiFi.h>

        #include <cctype>
        #include <cstdint>

        #include <omni/audio/audio_engine.hpp>
        #include <omni/features/mp3_player.hpp>
        #include <omni/features/mp3_player_config.hpp>

        namespace Mp3Config = OmniESP::Features::Mp3Player;

        namespace {

        String serverBaseUrl()
        {
            return String("http://")
                + Mp3Config::SD_SERVER_IP
                + ":"
                + String(Mp3Config::SD_SERVER_PORT);
        }

        bool httpGet(const String& url, String* response = nullptr)
        {
            HTTPClient client;

            client.setConnectTimeout(3000);
            client.setTimeout(5000);

            if (!client.begin(url)) {
                return false;
            }

            const int statusCode = client.GET();

            if (response != nullptr && statusCode >= 200 && statusCode < 300) {
                *response = client.getString();
            }

            client.end();

            return statusCode >= 200 && statusCode < 300;
        }

        bool normalizeMusicPath(const char* input, String& normalized)
        {
            if (input == nullptr) {
                return false;
            }

            String requested(input);

            if (requested.length() == 0 || requested.length() > 1024) {
                return false;
            }

            if (
                requested.indexOf('\\') >= 0
                || requested.indexOf('?') >= 0
                || requested.indexOf('#') >= 0
            ) {
                return false;
            }

            for (size_t i = 0; i < requested.length(); ++i) {
                const unsigned char character =
                    static_cast<unsigned char>(requested[i]);

                if (character < 0x20 || character == 0x7F) {
                    return false;
                }
            }

            String root = Mp3Config::MUSIC_DIRECTORY;

            while (root.length() > 1 && root.endsWith("/")) {
                root.remove(root.length() - 1);
            }

            if (root.length() == 0 || !root.startsWith("/")) {
                return false;
            }

            normalized = requested.startsWith("/")
                ? requested
                : root + "/" + requested;

            if (
                !normalized.startsWith(root)
                || (
                    normalized.length() > root.length()
                    && normalized[root.length()] != '/'
                )
                || normalized.length() <= root.length()
            ) {
                return false;
            }

            int segmentStart = 1;

            while (segmentStart < static_cast<int>(normalized.length())) {
                int segmentEnd = normalized.indexOf('/', segmentStart);

                if (segmentEnd < 0) {
                    segmentEnd = normalized.length();
                }

                const String segment = normalized.substring(
                    segmentStart,
                    segmentEnd
                );

                if (
                    segment.length() == 0
                    || segment == "."
                    || segment == ".."
                ) {
                    return false;
                }

                segmentStart = segmentEnd + 1;
            }

            return true;
        }

        String encodeQueryValue(const String& value)
        {
            static const char HEX[] = "0123456789ABCDEF";

            String encoded;
            encoded.reserve(value.length() * 3);

            for (size_t i = 0; i < value.length(); ++i) {
                const uint8_t character = static_cast<uint8_t>(value[i]);

                const bool unreserved =
                    (character >= 'A' && character <= 'Z')
                    || (character >= 'a' && character <= 'z')
                    || (character >= '0' && character <= '9')
                    || character == '-'
                    || character == '_'
                    || character == '.'
                    || character == '~';

                if (unreserved) {
                    encoded += static_cast<char>(character);
                } else {
                    encoded += '%';
                    encoded += HEX[(character >> 4) & 0x0F];
                    encoded += HEX[character & 0x0F];
                }
            }

            return encoded;
        }

        void skipWhitespace(const String& json, size_t& position)
        {
            while (
                position < json.length()
                && (
                    json[position] == ' '
                    || json[position] == '\t'
                    || json[position] == '\r'
                    || json[position] == '\n'
                )
            ) {
                ++position;
            }
        }

        bool parseJsonString(
            const String& json,
            size_t& position,
            String& output
        )
        {
            if (position >= json.length() || json[position] != '"') {
                return false;
            }

            ++position;
            output = "";

            while (position < json.length()) {
                const char character = json[position++];

                if (character == '"') {
                    return true;
                }

                if (static_cast<uint8_t>(character) < 0x20) {
                    return false;
                }

                if (character != '\\') {
                    output += character;
                    continue;
                }

                if (position >= json.length()) {
                    return false;
                }

                const char escaped = json[position++];

                switch (escaped) {
                    case '"':
                    case '\\':
                    case '/':
                        output += escaped;
                        break;

                    case 'b':
                        output += '\b';
                        break;

                    case 'f':
                        output += '\f';
                        break;

                    case 'n':
                        output += '\n';
                        break;

                    case 'r':
                        output += '\r';
                        break;

                    case 't':
                        output += '\t';
                        break;

                    default:
                        // Reject unsupported escapes rather than silently
                        // accepting a corrupted file path.
                        return false;
                }
            }

            return false;
        }

        bool parseFilesArray(
            const String& json,
            std::vector<String>& result
        )
        {
            result.clear();

            const int keyPosition = json.indexOf("\"files\"");

            if (keyPosition < 0) {
                return false;
            }

            size_t position = static_cast<size_t>(keyPosition) + 7;

            skipWhitespace(json, position);

            if (position >= json.length() || json[position++] != ':') {
                return false;
            }

            skipWhitespace(json, position);

            if (position >= json.length() || json[position++] != '[') {
                return false;
            }

            skipWhitespace(json, position);

            if (position < json.length() && json[position] == ']') {
                return true;
            }

            while (position < json.length()) {
                String path;

                if (!parseJsonString(json, position, path)) {
                    return false;
                }

                String normalized;

                if (!normalizeMusicPath(path.c_str(), normalized)) {
                    return false;
                }

                result.push_back(normalized);

                if (result.size() > 1000) {
                    return false;
                }

                skipWhitespace(json, position);

                if (position >= json.length()) {
                    return false;
                }

                if (json[position] == ']') {
                    return true;
                }

                if (json[position] != ',') {
                    return false;
                }

                ++position;
                skipWhitespace(json, position);
            }

            return false;
        }

        bool readJsonBoolean(
            const String& json,
            const char* key,
            bool& value
        )
        {
            const String token = String("\"") + key + "\"";
            const int keyPosition = json.indexOf(token);

            if (keyPosition < 0) {
                return false;
            }

            size_t position = static_cast<size_t>(keyPosition) + token.length();
            skipWhitespace(json, position);

            if (position >= json.length() || json[position++] != ':') {
                return false;
            }

            skipWhitespace(json, position);

            if (json.substring(position, position + 4) == "true") {
                value = true;
                return true;
            }

            if (json.substring(position, position + 5) == "false") {
                value = false;
                return true;
            }

            return false;
        }

        } // namespace

        namespace OmniESP {
        namespace Features {
        namespace Mp3Player {

        bool Runtime::serverStatusReady(const String& response) const
        {
            bool connected = false;
            bool cardPresent = false;

            return readJsonBoolean(response, "connected", connected)
                && readJsonBoolean(response, "present", cardPresent)
                && connected
                && cardPresent;
        }

        void Runtime::handleConnectionLoss()
        {
            if (playing_) {
                OmniESP::Audio::audioEngine().stopSong();
            }

            playing_ = false;
            currentIndex_ = -1;
            sessionOpen_ = false;
            serverAvailable_ = false;
            recoveryPending_ = true;
            lastRecoveryAttemptMs_ = millis();
        }

        bool Runtime::begin()
        {
            if (WiFi.status() != WL_CONNECTED) {
                handleConnectionLoss();
                return false;
            }

            String statusResponse;

            if (
                !httpGet(
                    serverBaseUrl() + Mp3Config::API_STATUS_ENDPOINT,
                    &statusResponse
                )
                || !serverStatusReady(statusResponse)
            ) {
                handleConnectionLoss();
                return false;
            }

            serverAvailable_ = true;

            if (sessionOpen_) {
                recoveryPending_ = false;
                lastRecoveryAttemptMs_ = 0;
                return true;
            }

            sessionOpen_ = httpGet(
                serverBaseUrl() + Mp3Config::API_OPEN_ENDPOINT
            );

            if (!sessionOpen_) {
                serverAvailable_ = false;
                recoveryPending_ = true;
                lastRecoveryAttemptMs_ = millis();
            } else {
                recoveryPending_ = false;
                lastRecoveryAttemptMs_ = 0;
            }

            return sessionOpen_;
        }

        bool Runtime::refreshFileList()
        {
            if (WiFi.status() != WL_CONNECTED || !begin()) {
                return false;
            }

            String response;

            if (!httpGet(
                serverBaseUrl() + Mp3Config::API_LIST_ENDPOINT,
                &response
            )) {
                return false;
            }

            std::vector<String> refreshedFiles;

            if (!parseFilesArray(response, refreshedFiles)) {
                return false;
            }

            String currentPath;

            if (
                currentIndex_ >= 0
                && currentIndex_ < static_cast<int>(files_.size())
            ) {
                currentPath = files_[static_cast<size_t>(currentIndex_)];
            }

            files_.swap(refreshedFiles);

            if (currentPath.length() > 0) {
                currentIndex_ = -1;

                for (size_t i = 0; i < files_.size(); ++i) {
                    if (files_[i] == currentPath) {
                        currentIndex_ = static_cast<int>(i);
                        break;
                    }
                }
            }

            return true;
        }

        std::size_t Runtime::fileCount() const
        {
            return files_.size();
        }

        String Runtime::filePath(std::size_t index) const
        {
            if (index >= files_.size()) {
                return String();
            }

            return files_[index];
        }

        String Runtime::fileName(std::size_t index) const
        {
            if (index >= files_.size()) {
                return String();
            }

            const String& path = files_[index];
            const int separator = path.lastIndexOf('/');

            return separator >= 0
                ? path.substring(separator + 1)
                : path;
        }

        bool Runtime::play(const char* filePath)
        {
            if (!begin()) {
                return false;
            }

            String normalizedPath;

            if (!normalizeMusicPath(filePath, normalizedPath)) {
                return false;
            }

            const String streamUrl =
                serverBaseUrl()
                + Mp3Config::API_FILE_ENDPOINT
                + "?song="
                + encodeQueryValue(normalizedPath);

            OmniESP::Audio::audioEngine().stopSong();

            playing_ = OmniESP::Audio::audioEngine().connecttohost(
                streamUrl.c_str()
            );

            if (playing_) {
                currentIndex_ = -1;

                for (size_t i = 0; i < files_.size(); ++i) {
                    if (files_[i] == normalizedPath) {
                        currentIndex_ = static_cast<int>(i);
                        break;
                    }
                }
            }

            return playing_;
        }

        bool Runtime::play(std::size_t index)
        {
            if (index >= files_.size()) {
                return false;
            }

            if (!play(files_[index].c_str())) {
                return false;
            }

            currentIndex_ = static_cast<int>(index);

            return true;
        }

        bool Runtime::next()
        {
            if (files_.empty()) {
                return false;
            }

            const std::size_t nextIndex =
                currentIndex_ < 0
                    ? 0
                    : (static_cast<std::size_t>(currentIndex_) + 1) % files_.size();

            return play(nextIndex);
        }

        bool Runtime::previous()
        {
            if (files_.empty()) {
                return false;
            }

            const std::size_t previousIndex =
                currentIndex_ <= 0
                    ? files_.size() - 1
                    : static_cast<std::size_t>(currentIndex_ - 1);

            return play(previousIndex);
        }

        int Runtime::currentIndex() const
        {
            return currentIndex_;
        }

        bool Runtime::pauseResume()
        {
            if (!playing_) {
                return false;
            }

            return OmniESP::Audio::audioEngine().pauseResume();
        }

        void Runtime::update()
        {
            if (WiFi.status() != WL_CONNECTED) {
                handleConnectionLoss();
                return;
            }

            if (playing_ && !OmniESP::Audio::audioEngine().isRunning()) {
                playing_ = false;
                currentIndex_ = -1;
                sessionOpen_ = false;
                serverAvailable_ = false;
                recoveryPending_ = true;
                lastRecoveryAttemptMs_ = millis();
            }

            // Retry server discovery only while playback is stopped; HTTPClient is synchronous.
            if (recoveryPending_) {
                const unsigned long now = millis();

                if (now - lastRecoveryAttemptMs_ >= 5000UL) {
                    lastRecoveryAttemptMs_ = now;

                    if (refreshFileList()) {
                        recoveryPending_ = false;
                        lastRecoveryAttemptMs_ = 0;
                    } else {
                        recoveryPending_ = true;
                    }
                }
            }
        }

        void Runtime::stop()
        {
            OmniESP::Audio::audioEngine().stopSong();

            playing_ = false;
            currentIndex_ = -1;

            if (sessionOpen_ && WiFi.status() == WL_CONNECTED) {
                httpGet(
                    serverBaseUrl() + Mp3Config::API_CLOSE_ENDPOINT
                );
            }

            sessionOpen_ = false;
            serverAvailable_ = false;
            recoveryPending_ = false;
            lastRecoveryAttemptMs_ = 0;
        }

        bool Runtime::isReady() const
        {
            return playing_
                && serverAvailable_
                && WiFi.status() == WL_CONNECTED
                && OmniESP::Audio::audioEngine().isRunning();
        }

        } // namespace Mp3Player
        } // namespace Features
        } // namespace OmniESP

        CPP;
    }
}
