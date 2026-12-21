import Foundation

enum MediaSandboxPath {
    static func resolve(_ path: String, under rootURL: URL, mustExist: Bool) throws -> URL {
        guard !path.isEmpty, path.utf8.count <= 1024, !path.contains("\0"), !path.hasPrefix("/") else {
            throw MediaSandboxPathError.invalidPath
        }
        let root = rootURL.standardizedFileURL.resolvingSymlinksInPath()
        var target = root
        for component in path.split(separator: "/", omittingEmptySubsequences: false) {
            guard !component.isEmpty, component != ".", component != ".." else {
                throw MediaSandboxPathError.invalidPath
            }
            target = target.appendingPathComponent(String(component)).resolvingSymlinksInPath()
            guard target.path.hasPrefix(root.path + "/") else {
                throw MediaSandboxPathError.invalidPath
            }
        }
        if mustExist {
            var isDirectory: ObjCBool = false
            guard FileManager.default.fileExists(atPath: target.path, isDirectory: &isDirectory),
                  !isDirectory.boolValue else { throw MediaSandboxPathError.notFound }
        }
        return target
    }

    /// The private file `MediaLibrary.save` hands to Photos: an existing
    /// regular file under `rootURL`, symlinks resolved, so a link inside the
    /// sandbox cannot export a file from outside it.
    static func savableFile(_ path: String, under rootURL: URL) -> URL? {
        try? resolve(path, under: rootURL, mustExist: true)
    }
}

private enum MediaSandboxPathError: Error { case invalidPath, notFound }
